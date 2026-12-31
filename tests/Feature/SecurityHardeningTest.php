<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentType;
use App\Models\FollowUp;
use App\Models\FollowUpEvidence;
use App\Models\Pkpt;
use App\Models\PkptItem;
use App\Models\User;
use App\Support\DocumentStorage;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Department $spiDept;
    private Department $keuDept;
    private Department $opsDept;
    private int $nipCounter = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed([
            DepartmentSeeder::class,
            RolePermissionSeeder::class,
            DocumentTypeSeeder::class,
        ]);

        $this->spiDept = Department::where('code', 'SPI')->firstOrFail();
        $this->keuDept = Department::where('code', 'KEU')->firstOrFail();
        $this->opsDept = Department::where('code', 'OPS')->firstOrFail();
    }

    private function makeUser(string $role, Department $dept, string $prefix = 'user'): User
    {
        $n = $this->nipCounter++;
        $user = User::create([
            'name' => ucfirst($prefix) . " {$n}",
            'email' => "{$prefix}{$n}@peb.co.id",
            'password' => Hash::make('password'),
            'department_id' => $dept->id,
            'position' => ucfirst($role),
            'nip' => sprintf('SEC-%04d', $n),
            'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_security_headers_are_applied_to_web_responses(): void
    {
        $response = $this->get(route('login'));

        $response->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_password_login_is_blocked_when_allow_password_login_is_false(): void
    {
        config(['auth.allow_password_login' => false]);
        $user = $this->makeUser('auditor', $this->spiDept, 'spi-auditor');

        $response = $this->post(route('login.post'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertStatus(403);
        $this->assertGuest();
    }

    public function test_legacy_verify_route_requires_authentication_and_enforces_auditee_authorization(): void
    {
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $keuManager = $this->makeUser('manager', $this->keuDept, 'keu-mgr');
        $opsManager = $this->makeUser('manager', $this->opsDept, 'ops-mgr');

        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $stType = DocumentType::where('slug', 'surat-tugas')->firstOrFail();

        $bakDoc = Document::create([
            'uuid' => (string) Str::uuid(),
            'document_type_id' => $bakType->id,
            'created_by' => $auditor->id,
            'department_id' => $this->keuDept->id,
            'title' => 'BAK Audit Keuangan',
            'audit_type' => 'advisory',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $stDoc = Document::create([
            'uuid' => (string) Str::uuid(),
            'document_type_id' => $stType->id,
            'created_by' => $auditor->id,
            'title' => 'ST-001/SPI/2026',
            'audit_type' => 'assurance',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        // Unauthenticated visitor must be redirected to login
        $this->get(route('document.verify', $bakDoc->uuid))
            ->assertRedirect(route('login'));

        // Cross-division Auditee is forbidden from viewing another division's BAK
        $this->actingAs($opsManager)
            ->get(route('document.verify', $bakDoc->uuid))
            ->assertStatus(403);

        // Auditee cannot view non-BAK internal SPI documents
        $this->actingAs($keuManager)
            ->get(route('document.verify', $stDoc->uuid))
            ->assertStatus(403);

        // Same-division Auditee can verify their BAK
        $this->actingAs($keuManager)
            ->get(route('document.verify', $bakDoc->uuid))
            ->assertStatus(200);

        // SPI Auditor can verify internal documents
        $this->actingAs($auditor)
            ->get(route('document.verify', $stDoc->uuid))
            ->assertStatus(200);
    }

    public function test_advisory_pdf_blocks_cross_division_and_non_bak_for_auditee(): void
    {
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $keuManager = $this->makeUser('manager', $this->keuDept, 'keu-mgr');
        $opsManager = $this->makeUser('manager', $this->opsDept, 'ops-mgr');

        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $lapType = DocumentType::where('slug', 'lap-konsultasi')->firstOrFail();

        $bakDoc = Document::create([
            'document_type_id' => $bakType->id,
            'created_by' => $auditor->id,
            'department_id' => $this->keuDept->id,
            'title' => 'BAK Konsultasi KEU',
            'audit_type' => 'advisory',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $lapDoc = Document::create([
            'document_type_id' => $lapType->id,
            'created_by' => $auditor->id,
            'department_id' => $this->keuDept->id,
            'title' => 'Laporan Konsultasi Internal',
            'audit_type' => 'advisory',
            'status' => Document::STATUS_APPROVED,
        ]);

        $this->actingAs($keuManager)
            ->get(route('advisory.pdf', $bakDoc))
            ->assertStatus(200);

        $this->actingAs($opsManager)
            ->get(route('advisory.pdf', $bakDoc))
            ->assertStatus(403);

        $this->actingAs($keuManager)
            ->get(route('advisory.pdf', $lapDoc))
            ->assertStatus(403);
    }

    public function test_monitoring_tl_parent_pdf_is_blocked_for_auditee_roles_and_allowed_for_auditor(): void
    {
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $staff = $this->makeUser('staff', $this->keuDept, 'keu-staff');
        $asman = $this->makeUser('asman', $this->keuDept, 'keu-asman');
        $manager = $this->makeUser('manager', $this->keuDept, 'keu-mgr');

        $mtlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $mtlDoc = Document::create([
            'document_type_id' => $mtlType->id,
            'created_by' => $auditor->id,
            'title' => 'Nomor : MTL-001/SPI/2026',
            'audit_type' => 'tindak_lanjut',
            'status' => Document::STATUS_DRAFT,
            'content' => json_encode([]),
        ]);

        foreach ([$staff, $asman, $manager] as $auditee) {
            $this->actingAs($auditee)
                ->get(route('other-activities.tl.pdf', $mtlDoc))
                ->assertStatus(403);
        }

        $this->actingAs($auditor)
            ->get(route('other-activities.tl.pdf', $mtlDoc))
            ->assertStatus(200);
    }

    public function test_cross_pkpt_attachment_access_returns_404(): void
    {
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $pkptType = DocumentType::where('slug', 'pkpt')->firstOrFail();

        $pkptA = Pkpt::create([
            'title' => 'PKPT 2026 A',
            'period_year' => 2026,
            'status' => 'draft',
            'created_by' => $auditor->id,
        ]);

        $pkptB = Pkpt::create([
            'title' => 'PKPT 2026 B',
            'period_year' => 2026,
            'status' => 'draft',
            'created_by' => $auditor->id,
        ]);

        $docA = Document::create([
            'document_type_id' => $pkptType->id,
            'pkpt_id' => $pkptA->id,
            'created_by' => $auditor->id,
            'title' => 'PKPT 2026 A',
            'audit_type' => 'pkpt',
            'status' => Document::STATUS_DRAFT,
        ]);

        $pathA = Storage::disk(DocumentStorage::PRIVATE_DISK)
            ->putFile('pkpt/attachments', UploadedFile::fake()->create('pkpt-a.pdf', 20, 'application/pdf'));

        $attA = DocumentAttachment::create([
            'document_id' => $docA->id,
            'uploaded_by' => $auditor->id,
            'file_name' => 'pkpt-a.pdf',
            'file_path' => $pathA,
            'file_type' => 'application/pdf',
            'file_size' => 20480,
            'category' => DocumentAttachment::CATEGORY_SUPPORTING,
        ]);

        $this->actingAs($auditor)
            ->get(route('pkpt.view-file', ['pkpt' => $pkptB->id, 'attachment' => $attA->id]))
            ->assertStatus(404);

        $this->actingAs($auditor)
            ->get(route('pkpt.download', ['pkpt' => $pkptB->id, 'attachment' => $attA->id]))
            ->assertStatus(404);

        $this->actingAs($auditor)
            ->get(route('pkpt.view-file', ['pkpt' => $pkptA->id, 'attachment' => $attA->id]))
            ->assertStatus(200);
    }

    public function test_private_storage_isolation_evidence_authorization_and_backup_zip_streaming(): void
    {
        $admin = $this->makeUser('admin', $this->spiDept, 'admin');
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $keuStaff = $this->makeUser('staff', $this->keuDept, 'keu-staff');
        $keuManager = $this->makeUser('manager', $this->keuDept, 'keu-mgr');
        $opsManager = $this->makeUser('manager', $this->opsDept, 'ops-mgr');

        // 1. PKPT upload lands on private 'local' disk, never on 'public'
        $pkptResp = $this->actingAs($auditor)->post(route('pkpt.store'), [
            'title' => 'PKPT Terproteksi 2026',
            'period_year' => 2026,
            'attachments' => [
                UploadedFile::fake()->create('pkpt-rahasia.pdf', 32, 'application/pdf'),
            ],
        ]);
        $pkptResp->assertRedirect();

        $pkptAttachment = DocumentAttachment::where('file_name', 'pkpt-rahasia.pdf')->firstOrFail();
        Storage::disk('local')->assertExists($pkptAttachment->file_path);
        Storage::disk('public')->assertMissing($pkptAttachment->file_path);

        // 2. Signed scan upload lands on private 'local' disk, never on 'public'
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $bakDoc = Document::create([
            'document_type_id' => $bakType->id,
            'created_by' => $auditor->id,
            'department_id' => $this->keuDept->id,
            'title' => 'BAK Signed Test',
            'audit_type' => 'advisory',
            'status' => Document::STATUS_READY_FOR_SIGNATURE,
        ]);

        $signedResp = $this->actingAs($keuManager)->post(route('approvals.upload_signed', $bakDoc), [
            'signed_file' => UploadedFile::fake()->create('bak-ttd-basah.pdf', 40, 'application/pdf'),
            'notes' => 'Sudah ditandatangani basah',
        ]);
        $signedResp->assertRedirect();

        $signedAttachment = DocumentAttachment::where('document_id', $bakDoc->id)
            ->where('category', DocumentAttachment::CATEGORY_SIGNED_DOCUMENT)
            ->firstOrFail();
        Storage::disk('local')->assertExists($signedAttachment->file_path);
        Storage::disk('public')->assertMissing($signedAttachment->file_path);

        // 3. FollowUpEvidence stored on 'local' disk obeys strict division/role auth & no /storage/ links in view
        $mtlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $mtlDoc = Document::create([
            'document_type_id' => $mtlType->id,
            'created_by' => $auditor->id,
            'title' => 'Nomor : MTL-SEC/SPI/2026',
            'audit_type' => 'tindak_lanjut',
            'status' => Document::STATUS_DRAFT,
            'content' => json_encode([]),
        ]);

        $followUp = FollowUp::create([
            'document_id' => $mtlDoc->id,
            'auditee_department_id' => $this->keuDept->id,
            'finding' => 'Temuan keamanan berkas',
            'recommendation' => 'Simpan pada disk privat',
            'due_date' => now()->addDays(14),
            'status' => 'open',
            'assigned_to' => $keuStaff->id,
            'approval_status' => 'pending',
            'created_by' => $auditor->id,
        ]);

        $evidencePath = UploadedFile::fake()
            ->create('bukti.pdf', 25, 'application/pdf')
            ->store('follow-up-evidences', DocumentStorage::PRIVATE_DISK);
        Storage::disk('local')->assertExists($evidencePath);
        Storage::disk('public')->assertMissing($evidencePath);
        $sanitized = DocumentStorage::sanitizeFileName("../../evil-name;bukti\r\n.pdf");
        $this->assertStringNotContainsString('..', $sanitized);
        $this->assertStringNotContainsString('/', $sanitized);
        $this->assertStringNotContainsString('\\', $sanitized);
        $this->assertStringNotContainsString(';', $sanitized);
        $this->assertStringNotContainsString("\r", $sanitized);
        $this->assertStringNotContainsString("\n", $sanitized);
        $this->assertStringEndsWith('.pdf', $sanitized);

        $evidence = FollowUpEvidence::create([
            'follow_up_id' => $followUp->id,
            'uploaded_by' => $keuStaff->id,
            'file_name' => 'bukti.pdf',
            'file_path' => $evidencePath,
            'file_type' => 'application/pdf',
            'file_size' => 25600,
        ]);

        // Cross-division Auditee blocked (403)
        $this->actingAs($opsManager)
            ->get(route('auditee.view-evidence', $evidence))
            ->assertStatus(403);
        $this->actingAs($opsManager)
            ->get(route('auditee.download-evidence', $evidence))
            ->assertStatus(403);

        // Same-division Auditee & Auditor permitted (200)
        $this->actingAs($keuManager)
            ->get(route('auditee.view-evidence', $evidence))
            ->assertStatus(200);
        $this->actingAs($keuManager)
            ->get(route('auditee.download-evidence', $evidence))
            ->assertStatus(200);
        $this->actingAs($auditor)
            ->get(route('auditee.view-evidence', $evidence))
            ->assertStatus(200);

        // Auditee detail page must link to protected route and never raw /storage/
        $showResp = $this->actingAs($keuManager)->get(route('auditee.show', $followUp));
        $showResp->assertStatus(200)
            ->assertSee(route('auditee.view-evidence', $evidence))
            ->assertSee(route('auditee.download-evidence', $evidence))
            ->assertDontSee('/storage/' . $evidencePath);

        // 4. Backup download streams valid ZIP including files stored on private 'local' disk
        $backupResp = $this->actingAs($admin)->post(route('admin.backup.download'), [
            'module' => 'all',
            'year' => 'all',
        ]);
        $backupResp->assertStatus(200);

        $zipBytes = $backupResp->streamedContent();
        $this->assertNotEmpty($zipBytes);

        $tmpZip = tempnam(sys_get_temp_dir(), 'simak_backup_test_');
        file_put_contents($tmpZip, $zipBytes);

        try {
            $zip = new ZipArchive();
            $this->assertSame(true, $zip->open($tmpZip));
            $entryNames = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryNames[] = $zip->getNameIndex($i);
            }
            $zip->close();

            $this->assertNotEmpty($entryNames);
            $this->assertTrue(
                collect($entryNames)->contains(fn (string $name) => str_contains($name, 'pkpt-rahasia.pdf')),
                'Expected private-disk PKPT attachment to be included in backup ZIP.'
            );
            $this->assertTrue(
                collect($entryNames)->contains(fn (string $name) => str_contains($name, 'bak-ttd-basah.pdf')),
                'Expected private-disk signed scan to be included in backup ZIP.'
            );
            $this->assertTrue(
                collect($entryNames)->contains(fn (string $name) => str_contains($name, 'bukti.pdf')),
                'Expected private-disk follow-up evidence to be included in backup ZIP.'
            );
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_qa_and_pkpt_lainnya_use_protected_private_storage_routes(): void
    {
        $auditor = $this->makeUser('auditor', $this->spiDept, 'auditor');
        $keuManager = $this->makeUser('manager', $this->keuDept, 'keu-mgr');

        // 1. QA upload-only document (PK-QA) links via attachments.view & attachments.download
        $pkQaType = DocumentType::where('slug', 'pk-qa')->firstOrFail();
        $qaDoc = Document::create([
            'document_type_id' => $pkQaType->id,
            'created_by' => $auditor->id,
            'title' => 'Program Kerja QA 2026',
            'audit_type' => 'qa',
            'status' => Document::STATUS_DRAFT,
        ]);

        $qaPath = UploadedFile::fake()
            ->create('pk-qa-2026.pdf', 24, 'application/pdf')
            ->store('qa/attachments', DocumentStorage::PRIVATE_DISK);
        Storage::disk('local')->assertExists($qaPath);
        Storage::disk('public')->assertMissing($qaPath);

        $qaAttachment = DocumentAttachment::create([
            'document_id' => $qaDoc->id,
            'uploaded_by' => $auditor->id,
            'file_name' => 'pk-qa-2026.pdf',
            'file_path' => $qaPath,
            'file_type' => 'application/pdf',
            'file_size' => 24576,
            'category' => DocumentAttachment::CATEGORY_SUPPORTING,
        ]);

        $qaResp = $this->actingAs($auditor)->get(route('other-activities.qa.show', $qaDoc));
        $qaResp->assertStatus(200)
            ->assertSee(route('attachments.view', $qaAttachment->id))
            ->assertSee(route('attachments.download', $qaAttachment->id))
            ->assertDontSee('/storage/' . $qaPath);

        $this->actingAs($auditor)
            ->get(route('attachments.view', $qaAttachment->id))
            ->assertStatus(200);
        $this->actingAs($auditor)
            ->get(route('attachments.download', $qaAttachment->id))
            ->assertStatus(200);

        $this->actingAs($keuManager)
            ->get(route('attachments.view', $qaAttachment->id))
            ->assertStatus(403);
        $this->actingAs($keuManager)
            ->get(route('attachments.download', $qaAttachment->id))
            ->assertStatus(403);

        // 2. PKPT Lainnya links via pkpt.lainnya.view-file & pkpt.lainnya.download
        $pkpt = Pkpt::create([
            'title' => 'PKPT 2026 Lainnya',
            'period_year' => 2026,
            'status' => 'draft',
            'created_by' => $auditor->id,
        ]);

        $lainnyaPath = UploadedFile::fake()
            ->create('objek-lainnya.pdf', 20, 'application/pdf')
            ->store('pkpt-lainnya', DocumentStorage::PRIVATE_DISK);
        Storage::disk('local')->assertExists($lainnyaPath);
        Storage::disk('public')->assertMissing($lainnyaPath);

        $lainnya = PkptItem::create([
            'pkpt_id' => $pkpt->id,
            'audit_object' => 'Audit Pengadaan Energi',
            'audit_type' => 'terjadwal',
            'auditee_department_id' => $this->keuDept->id,
            'attachment_path' => $lainnyaPath,
        ]);

        $this->actingAs($auditor)
            ->get(route('pkpt.lainnya.index'))
            ->assertStatus(200)
            ->assertSee(route('pkpt.lainnya.download', $lainnya))
            ->assertDontSee('/storage/' . $lainnyaPath);

        $this->actingAs($auditor)
            ->get(route('pkpt.lainnya.show', $lainnya))
            ->assertStatus(200)
            ->assertSee(route('pkpt.lainnya.view-file', $lainnya))
            ->assertSee(route('pkpt.lainnya.download', $lainnya))
            ->assertDontSee('/storage/' . $lainnyaPath);

        $this->actingAs($auditor)
            ->get(route('pkpt.lainnya.view-file', $lainnya))
            ->assertStatus(200);
        $this->actingAs($auditor)
            ->get(route('pkpt.lainnya.download', $lainnya))
            ->assertStatus(200);

        $this->actingAs($keuManager)
            ->get(route('pkpt.lainnya.view-file', $lainnya))
            ->assertStatus(403);
        $this->actingAs($keuManager)
            ->get(route('pkpt.lainnya.download', $lainnya))
            ->assertStatus(403);
    }
}
