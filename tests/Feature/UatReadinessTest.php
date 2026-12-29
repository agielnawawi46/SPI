<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Pkpt;
use App\Models\PkptItem;
use App\Models\SpiNotification;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;
use ZipArchive;

class UatReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $auditor;
    private User $kspi;
    private User $direktur;
    private User $komisaris;
    private User $managerKeu;
    private User $staffBilling;
    private User $managerOps;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentSeeder::class);
        $this->seed(DocumentTypeSeeder::class);

        $spiDept = Department::where('code', 'SPI')->firstOrFail();
        $auditDept = Department::where('code', 'ST_AUDIT')->firstOrFail();
        $keuDept = Department::where('code', 'KEU')->firstOrFail();
        $stDept = Department::where('code', 'ST_BS')->firstOrFail();
        $opsDept = Department::where('code', 'OPS')->firstOrFail();

        $this->admin = $this->makeUser('Admin UAT', 'admin.uat@peb.co.id', 'admin', null, 'UAT-ADM-01');
        $this->auditor = $this->makeUser('Auditor UAT', 'auditor.uat@peb.co.id', 'auditor', $auditDept->id, 'UAT-AUD-01');
        $this->kspi = $this->makeUser('KSPI UAT', 'kspi.uat@peb.co.id', 'kspi', $spiDept->id, 'UAT-KSPI-01');
        $this->direktur = $this->makeUser('Direktur UAT', 'dir.uat@peb.co.id', 'direktur', null, 'UAT-DIR-01');
        $this->komisaris = $this->makeUser('Komisaris UAT', 'kom.uat@peb.co.id', 'komisaris', null, 'UAT-KOM-01');
        $this->managerKeu = $this->makeUser('Manager KEU UAT', 'mgr.keu.uat@peb.co.id', 'manager', $keuDept->id, 'UAT-MGR-01');
        $this->staffBilling = $this->makeUser('Staff BS UAT', 'staff.bs.uat@peb.co.id', 'staff', $stDept->id, 'UAT-STF-01');
        $this->managerOps = $this->makeUser('Manager OPS UAT', 'mgr.ops.uat@peb.co.id', 'manager', $opsDept->id, 'UAT-MGR-02');
    }

    private function makeUser(string $name, string $email, string $role, ?int $departmentId, string $nip, bool $isActive = true): User
    {
        $user = User::create([
            'name'          => $name,
            'email'         => $email,
            'nip'           => $nip,
            'password'      => bcrypt('password'),
            'department_id' => $departmentId,
            'position'      => strtoupper($role),
            'is_active'     => $isActive,
        ]);
        $user->assignRole($role);
        return $user;
    }

    public function test_inactive_user_and_non_corporate_google_account_are_blocked(): void
    {
        $inactive = $this->makeUser('Nonaktif', 'nonaktif@peb.co.id', 'staff', $this->staffBilling->department_id, 'UAT-OFF-01', false);

        $this->actingAs($inactive)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();

        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getEmail')->andReturn('pribadi@gmail.com');
        $socialiteUser->shouldReceive('getName')->andReturn('Personal User');
        $socialiteUser->shouldReceive('getId')->andReturn('personal-123');
        $socialiteUser->shouldReceive('getAvatar')->andReturn(null);

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'pribadi@gmail.com']);
        $this->assertGuest();
    }

    public function test_dashboards_and_live_search_render_and_scope_correctly_per_role(): void
    {
        $this->actingAs($this->komisaris)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Navigasi Utama')
            ->assertDontSee('Realisasi PKPT');

        $this->actingAs($this->staffBilling)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Total TL Anda')
            ->assertDontSee('Realisasi PKPT');

        $this->actingAs($this->auditor)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Total Tindak Lanjut')
            ->assertSee('Realisasi PKPT');

        $stgType = DocumentType::where('slug', 'surat-tugas')->firstOrFail();
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();

        Document::create([
            'title'            => 'UAT-STG-CONFIDENTIAL',
            'document_type_id' => $stgType->id,
            'audit_type'       => 'terjadwal',
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
        ]);

        Document::create([
            'title'            => 'UAT-BAK-KEU-SHARED',
            'document_type_id' => $bakType->id,
            'created_by'       => $this->staffBilling->id,
            'department_id'    => $this->staffBilling->department_id,
            'status'           => Document::STATUS_DRAFT,
        ]);

        $this->actingAs($this->auditor)
            ->getJson(route('dashboard.search', ['q' => 'UAT-', 'module' => 'all']))
            ->assertStatus(200)
            ->assertJsonFragment(['nama' => 'UAT-STG-CONFIDENTIAL']);

        $staffSearch = $this->actingAs($this->staffBilling)
            ->getJson(route('dashboard.search', ['q' => 'UAT-', 'module' => 'all']));
        $staffSearch->assertStatus(200)
            ->assertJsonFragment(['nama' => 'UAT-BAK-KEU-SHARED'])
            ->assertJsonMissing(['nama' => 'UAT-STG-CONFIDENTIAL']);
    }

    public function test_assurance_upload_only_advisory_lap_konsultasi_and_attachment_access_controls(): void
    {
        $pkaType = DocumentType::where('slug', 'program-kerja')->firstOrFail();
        $lapType = DocumentType::where('slug', 'lap-konsultasi')->firstOrFail();
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();

        // 1. Auditor creates upload-only Program Kerja Audit -> approved immediately
        $this->actingAs($this->auditor)
            ->post(route('assurance.store'), [
                'title'            => 'PKA-UAT-2026',
                'document_type_id' => $pkaType->id,
                'audit_type'       => 'terjadwal',
                'attachments'      => [UploadedFile::fake()->create('pka-uat.pdf', 80, 'application/pdf')],
            ])
            ->assertRedirect();

        $pkaDoc = Document::where('title', 'PKA-UAT-2026')->firstOrFail();
        $this->assertSame(Document::STATUS_APPROVED, $pkaDoc->status);
        $pkaAtt = $pkaDoc->attachments()->firstOrFail();

        // 2. Auditor creates Laporan Konsultasi -> Auditee cannot list, view, or download attachment
        $this->actingAs($this->auditor)
            ->post(route('advisory.store'), [
                'title'            => 'LAP-KONS-UAT-2026',
                'document_type_id' => $lapType->id,
                'attachment'       => UploadedFile::fake()->create('lap-konsultasi.pdf', 60, 'application/pdf'),
            ])
            ->assertRedirect();

        $lapDoc = Document::where('title', 'LAP-KONS-UAT-2026')->firstOrFail();
        $lapAtt = $lapDoc->attachments()->firstOrFail();

        $this->actingAs($this->staffBilling)->get(route('advisory.index', ['type' => 'lap-konsultasi']))->assertStatus(403);
        $this->actingAs($this->staffBilling)->get(route('advisory.show', $lapDoc))->assertStatus(403);
        $this->actingAs($this->staffBilling)->get(route('attachments.view', $lapAtt))->assertStatus(403);
        $this->actingAs($this->staffBilling)->get(route('attachments.download', $lapAtt))->assertStatus(403);
        $this->actingAs($this->staffBilling)->get(route('documents.download', $lapDoc))->assertStatus(403);
        $this->actingAs($this->staffBilling)->get(route('attachments.download', $pkaAtt))->assertStatus(403);

        // 3. BAK attachment isolation across divisions; Komisaris read-only cannot delete attachments
        $bak = Document::create([
            'title'            => 'BAK-ATTACHMENT-KEU',
            'document_type_id' => $bakType->id,
            'created_by'       => $this->staffBilling->id,
            'department_id'    => $this->staffBilling->department_id,
            'status'           => Document::STATUS_DRAFT,
        ]);
        $bakPath = UploadedFile::fake()->create('lampiran-bak.pdf', 50, 'application/pdf')->store('attachments', 'public');
        $bakAtt = $bak->attachments()->create([
            'uploaded_by' => $this->staffBilling->id,
            'file_name'   => 'lampiran-bak.pdf',
            'file_path'   => $bakPath,
            'file_type'   => 'application/pdf',
            'file_size'   => 1024,
        ]);

        $this->actingAs($this->managerOps)->get(route('attachments.download', $bakAtt))->assertStatus(403);
        $this->actingAs($this->managerKeu)->get(route('attachments.download', $bakAtt))->assertStatus(200);
        $this->actingAs($this->managerKeu)->get(route('documents.download', $bak))->assertStatus(200);

        $this->actingAs($this->komisaris)
            ->delete(route('documents.destroy-attachment', [$bak, $bakAtt]))
            ->assertStatus(403);
        $this->actingAs($this->managerOps)
            ->delete(route('documents.destroy-attachment', [$bak, $bakAtt]))
            ->assertStatus(403);
    }

    public function test_kegiatan_lainnya_pkpt_lainnya_reopen_kk_and_laporan_kinerja_flows(): void
    {
        // 1. Pendamping Eksternal & QA upload-only
        $lhaEksType = DocumentType::where('slug', 'lha-eksternal')->firstOrFail();
        $pkQaType = DocumentType::where('slug', 'pk-qa')->firstOrFail();

        $this->actingAs($this->auditor)
            ->post(route('other-activities.pendamping.store'), [
                'title'            => 'LHA-EKS-UAT',
                'document_type_id' => $lhaEksType->id,
                'attachments'      => [UploadedFile::fake()->create('lha-eks.pdf', 50, 'application/pdf')],
            ])
            ->assertRedirect(route('other-activities.pendamping.index'));

        $this->actingAs($this->auditor)
            ->post(route('other-activities.qa.store'), [
                'title'            => 'PK-QA-UAT',
                'document_type_id' => $pkQaType->id,
                'attachments'      => [UploadedFile::fake()->create('pk-qa.pdf', 50, 'application/pdf')],
            ])
            ->assertRedirect();

        // 2. Monitoring TL create + PDF export
        $tlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $this->actingAs($this->auditor)
            ->post(route('other-activities.tl.store'), [
                'document_type_id' => $tlType->id,
                'title'            => 'MON-TL-UAT-2026',
                'judul_dokumen'    => 'MONITORING DAN EVALUASI TINDAK LANJUT',
                'header_text'   => 'PT PELAYANAN ENERGI BATAM',
                'items'         => [[
                    'rows' => [[
                        'lha'         => 'Temuan UAT 1',
                        'rekomendasi' => 'Perbaiki dokumentasi',
                        'pic_tl'      => $this->staffBilling->name,
                        'pic_email'   => $this->staffBilling->email,
                        'jatuh_tempo' => now()->addDays(10)->toDateString(),
                    ]],
                ]],
            ])
            ->assertRedirect(route('other-activities.tl.index'));

        $tlDoc = Document::where('title', 'MON-TL-UAT-2026')->firstOrFail();
        $this->actingAs($this->auditor)->get(route('other-activities.tl.pdf', $tlDoc))
            ->assertStatus(200);

        // 3. PKPT Lainnya permissions & CRUD
        $pkpt = Pkpt::create([
            'title'       => 'PKPT UAT 2026',
            'period_year' => 2026,
            'status'      => 'approved',
            'created_by'  => $this->auditor->id,
        ]);

        $this->actingAs($this->staffBilling)->get(route('pkpt.lainnya.index'))->assertStatus(403);
        $this->actingAs($this->staffBilling)->post(route('pkpt.lainnya.store'), [
            'pkpt_id'      => $pkpt->id,
            'audit_object' => 'Hack Item',
        ])->assertStatus(403);

        $this->actingAs($this->auditor)
            ->post(route('pkpt.lainnya.store'), [
                'pkpt_id'               => $pkpt->id,
                'audit_object'          => 'Audit Operasional Billing',
                'auditee_department_id' => $this->managerKeu->department_id,
                'planned_start'         => '2026-06-01',
                'planned_end'           => '2026-06-15',
            ])
            ->assertRedirect(route('pkpt.lainnya.index'));

        $this->assertDatabaseHas('pkpt_items', ['audit_object' => 'Audit Operasional Billing']);

        // 4. Kertas Kerja PKPT finalize & Admin-only reopen
        $kkType = DocumentType::where('slug', 'kertas-kerja-pkpt')->firstOrFail();
        $kkDoc = Document::create([
            'pkpt_id'          => $pkpt->id,
            'document_type_id' => $kkType->id,
            'title'            => 'Kertas Kerja PKPT: ' . $pkpt->title,
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
            'content'          => '',
        ]);
        $this->actingAs($this->auditor)->post(route('approvals.submit', ['type' => 'document', 'id' => $kkDoc->id]));
        $this->assertSame(Document::STATUS_APPROVED, $kkDoc->fresh()->status);

        $this->actingAs($this->auditor)->post(route('pkpt.reopen-kertas-kerja', $pkpt))->assertStatus(403);
        $this->actingAs($this->admin)->post(route('pkpt.reopen-kertas-kerja', $pkpt))->assertRedirect();
        $this->assertSame(Document::STATUS_DRAFT, $kkDoc->fresh()->status);

        // 5. Laporan Kinerja upload & Komisaris read-only view vs Staff forbidden
        $this->actingAs($this->auditor)
            ->post(route('performance-reports.store'), [
                'title'       => 'Laporan Kinerja Des 2026',
                'content'     => 'Ringkasan capaian bulan Desember.',
                'attachments' => [UploadedFile::fake()->create('lap-kinerja.pdf', 75, 'application/pdf')],
            ])
            ->assertRedirect(route('performance-reports.index'));

        $reportDoc = Document::where('title', 'Laporan Kinerja Des 2026')->firstOrFail();
        $this->actingAs($this->komisaris)->get(route('performance-reports.show', $reportDoc))->assertStatus(200);
        $this->actingAs($this->staffBilling)->get(route('performance-reports.index'))->assertStatus(403);
        $this->actingAs($this->komisaris)->post(route('performance-reports.store'), ['title' => 'Nope'])->assertStatus(403);
    }

    public function test_notifications_audit_trail_and_admin_backup_zip_download(): void
    {
        // 1. Notifications API & ownership guard
        $notif = SpiNotification::create([
            'user_id' => $this->staffBilling->id,
            'title'   => 'Notif UAT',
            'message' => 'Harap unggah scan 2 TTD',
            'type'    => 'info',
            'link'    => route('dashboard'),
        ]);

        $this->actingAs($this->staffBilling)
            ->getJson(route('notifications.unread'))
            ->assertStatus(200)
            ->assertJson(['count' => 1]);

        $this->actingAs($this->managerOps)
            ->postJson(route('notifications.read', $notif))
            ->assertStatus(403);

        $this->actingAs($this->staffBilling)
            ->postJson(route('notifications.read', $notif))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->actingAs($this->staffBilling)
            ->getJson(route('notifications.unread'))
            ->assertJson(['count' => 0]);

        // 2. Audit trail logging from state-changing actions & Admin filter page
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $this->actingAs($this->staffBilling)
            ->post(route('advisory.store'), [
                'document_type_id'       => $bakType->id,
                'title'                  => 'BAK-BACKUP-UAT-2026',
                'auditee_id'             => $this->managerKeu->id,
                'deskripsi_permasalahan' => 'Uji Backup ZIP',
                'tujuan_konsultasi'      => 'Verifikasi PDF dalam ZIP',
                'attachments'            => [UploadedFile::fake()->create('bak-lampiran.pdf', 40, 'application/pdf')],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->staffBilling->id,
            'action'  => 'create',
        ]);

        $this->actingAs($this->staffBilling)->get(route('admin.audit-trail'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('admin.audit-trail', ['action' => 'create']))
            ->assertStatus(200)
            ->assertSee($this->staffBilling->name)
            ->assertSee('POST advisory');

        // 3. Admin Backup & Download ZIP
        $this->actingAs($this->auditor)->get(route('admin.backup.index'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('admin.backup.index'))
            ->assertStatus(200)
            ->assertSee('Layanan Advisory');

        $zipResp = $this->actingAs($this->admin)
            ->post(route('admin.backup.download'), [
                'module' => 'all',
                'year'   => 'all',
            ]);

        $zipResp->assertStatus(200);
        $zipBytes = $zipResp->streamedContent();
        $this->assertNotEmpty($zipBytes);

        $tmpZip = tempnam(sys_get_temp_dir(), 'uat_zip_');
        file_put_contents($tmpZip, $zipBytes);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpZip) === true);
        $this->assertGreaterThanOrEqual(2, $zip->numFiles); // at least attachment + generated BAK PDF
        $zip->close();
        @unlink($tmpZip);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action'  => 'backup',
        ]);
    }
}
