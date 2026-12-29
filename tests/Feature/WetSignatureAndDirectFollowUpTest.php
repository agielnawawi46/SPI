<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentType;
use App\Models\FollowUp;
use App\Models\SpiNotification;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WetSignatureAndDirectFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $auditor;
    private User $kspi;
    private User $direktur;
    private User $managerKeu;
    private User $asmanRev;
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

        $keuDept = Department::where('code', 'KEU')->first();
        $amDept  = Department::where('code', 'AM_RB')->first();
        $stDept  = Department::where('code', 'ST_BS')->first();
        $opsDept = Department::where('code', 'OPS')->first();
        $spiDept = Department::where('code', 'SPI')->first();

        $this->admin = $this->makeUser('Admin', 'admin@peb.test', 'admin', $spiDept?->id);
        $this->auditor = $this->makeUser('Auditor SPI', 'auditor@peb.test', 'auditor', $spiDept?->id);
        $this->kspi = $this->makeUser('Kepala SPI', 'kspi@peb.test', 'kspi', $spiDept?->id);
        $this->direktur = $this->makeUser('Direktur', 'direktur@peb.test', 'direktur', null);

        $this->managerKeu = $this->makeUser('Manager KEU', 'mgr.keu@peb.test', 'manager', $keuDept->id);
        $this->asmanRev = $this->makeUser('Asman RB', 'asman.rb@peb.test', 'asman', $amDept->id);
        $this->staffBilling = $this->makeUser('Staff BS', 'staff.bs@peb.test', 'staff', $stDept->id);
        $this->managerOps = $this->makeUser('Manager OPS', 'mgr.ops@peb.test', 'manager', $opsDept->id);
    }

    private function makeUser(string $name, string $email, string $role, ?int $departmentId): User
    {
        $user = User::create([
            'name'          => $name,
            'email'         => $email,
            'password'      => bcrypt('password'),
            'department_id' => $departmentId,
            'position'      => strtoupper($role),
            'nip'           => (string) rand(100000, 999999),
            'is_active'     => true,
        ]);
        $user->assignRole($role);
        return $user;
    }

    public function test_surat_tugas_follows_option_2_wet_signature_workflow_without_qr_code(): void
    {
        $stgType = DocumentType::where('slug', 'surat-tugas')->firstOrFail();

        $document = Document::create([
            'title'            => '001/STG/2026',
            'document_type_id' => $stgType->id,
            'audit_type'       => 'terjadwal',
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
            'jabatan_direktur' => 'Direktur',
            'nama_direktur'    => 'Budi Direktur',
        ]);

        // 1. Auditor submits to KSPI
        $this->actingAs($this->auditor)
            ->post(route('approvals.submit', ['type' => 'document', 'id' => $document->id]))
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_PENDING_KSPI, $document->status);
        $this->assertNull($document->qr_code_path);

        // 2. KSPI approves substance -> pending_direktur
        $kspiApproval = $document->approvals()->where('approval_level', 1)->whereNull('action')->firstOrFail();
        $this->actingAs($this->kspi)
            ->post(route('approvals.action', $kspiApproval), ['action' => 'approve'])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_PENDING_DIREKTUR, $document->status);

        // 3. Direktur requests revision -> revised
        $dirApproval = $document->approvals()->where('approval_level', 2)->whereNull('action')->firstOrFail();
        $this->actingAs($this->direktur)
            ->post(route('approvals.action', $dirApproval), [
                'action'   => 'reject',
                'comments' => 'Perbaiki periode audit',
            ])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_REVISED, $document->status);
        $this->assertTrue($document->canBeEditedBy($this->auditor));

        // 4. Auditor resubmits -> KSPI approves -> Direktur approves substance -> ready_for_signature (NO QR!)
        $this->actingAs($this->auditor)->post(route('approvals.submit', ['type' => 'document', 'id' => $document->id]));
        $kspiApproval2 = $document->approvals()->where('approval_level', 1)->whereNull('action')->firstOrFail();
        $this->actingAs($this->kspi)->post(route('approvals.action', $kspiApproval2), ['action' => 'approve']);
        $dirApproval2 = $document->approvals()->where('approval_level', 2)->whereNull('action')->firstOrFail();
        $this->actingAs($this->direktur)->post(route('approvals.action', $dirApproval2), ['action' => 'approve']);

        $document->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $document->status);
        $this->assertNull($document->qr_code_path);
        $this->assertNull($document->approved_at);
        $this->assertFalse($document->canBeEditedBy($this->auditor));
        $this->assertFalse($document->canBeEditedBy($this->admin));

        // PDF render does not contain QR image or barcode markup
        $pdfHtml = view('assurance.pdf.stg', compact('document'))->render();
        $this->assertStringNotContainsString('QR Code', $pdfHtml);

        // 5. Auditor uploads wet-signed scan PDF -> pending_signed_verification
        $this->actingAs($this->auditor)
            ->post(route('approvals.upload_signed', $document), [
                'signed_file' => UploadedFile::fake()->create('stg-signed-v1.pdf', 100, 'application/pdf'),
                'notes'       => 'Sudah TTD Direktur',
            ])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_PENDING_SIGNED_VERIFICATION, $document->status);
        $this->assertSame(1, $document->signedDocuments()->count());
        $this->assertTrue($document->isDigitalFormWorkflow());

        // 6. KSPI rejects blurry scan -> back to ready_for_signature
        $this->actingAs($this->kspi)
            ->post(route('approvals.verify_signed', $document), [
                'action'   => 'reject',
                'comments' => 'Scan buram, ulangi',
            ])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $document->status);
        $this->assertSame('Scan buram, ulangi', $document->signed_rejection_note);

        // 7. Auditor uploads clear scan -> KSPI confirms -> approved (Closed)
        $this->actingAs($this->auditor)
            ->post(route('approvals.upload_signed', $document), [
                'signed_file' => UploadedFile::fake()->create('stg-signed-final.pdf', 150, 'application/pdf'),
            ]);

        $this->actingAs($this->kspi)
            ->post(route('approvals.verify_signed', $document), [
                'action'   => 'confirm',
                'comments' => 'Lengkap dan sah',
            ])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertNotNull($document->approved_at);
        $this->assertNull($document->signed_rejection_note);
        $this->assertSame(1, $document->signedDocuments()->count());

        $showResp = $this->actingAs($this->auditor)->get(route('assurance.show', $document));
        $showResp->assertStatus(200);
        $showResp->assertSee('TTD Basah Terkonfirmasi');
        $showResp->assertDontSee('Verifikasi Digital');
    }

    public function test_bak_option_b_and_division_visibility_across_staff_asman_manager(): void
    {
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();

        // Staff Billing creates BAK selecting Manager KEU as Pimpinan Klien
        $this->actingAs($this->staffBilling)
            ->post(route('advisory.store'), [
                'document_type_id'       => $bakType->id,
                'title'                  => '01/FM-KONS/2026',
                'auditee_id'             => $this->managerKeu->id,
                'auditee'                => 'DIVISI KEUANGAN',
                'nama_jabatan'           => 'Manager KEU',
                'nama_pimpinan_klien'    => 'Manager KEU',
                'deskripsi_permasalahan' => 'Konsultasi rekonsiliasi',
                'tujuan_konsultasi'      => 'Keselarasan SOP',
            ])
            ->assertRedirect();

        $bak = Document::where('title', '01/FM-KONS/2026')->firstOrFail();
        $this->assertSame($this->staffBilling->department_id, $bak->department_id);

        // Asman RB and Manager KEU in same division can view; Manager OPS cannot
        $this->actingAs($this->asmanRev)->get(route('advisory.index', ['type' => 'bak']))
            ->assertStatus(200)->assertSee('01/FM-KONS/2026');
        $this->actingAs($this->asmanRev)->get(route('advisory.show', $bak))
            ->assertStatus(200);
        $this->actingAs($this->managerKeu)->get(route('advisory.show', $bak))
            ->assertStatus(200);
        $this->actingAs($this->managerOps)->get(route('advisory.show', $bak))
            ->assertStatus(403);

        // Staff submits BAK -> pending_kspi
        $this->actingAs($this->staffBilling)
            ->post(route('approvals.submit', ['type' => 'document', 'id' => $bak->id]))
            ->assertRedirect();
        $bak->refresh();
        $this->assertSame(Document::STATUS_PENDING_KSPI, $bak->status);

        // Pilihan B: KSPI approves with review & alasan -> directly ready_for_signature (no pending_auditee, no QR)
        $kspiApproval = $bak->approvals()->where('approval_level', 1)->whereNull('action')->firstOrFail();
        $this->actingAs($this->kspi)
            ->post(route('approvals.action', $kspiApproval), [
                'action'            => 'approve',
                'review_permohonan' => 'Layak ditindaklanjuti',
                'alasan'            => 'Sesuai ruang lingkup SPI',
            ])
            ->assertRedirect();

        $bak->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $bak->status);
        $this->assertNull($bak->qr_code_path);
        $this->assertNull($bak->qr_code_path_auditee);

        // Pilihan B: Same-division Auditee (Staff/Asman/Manager) CAN upload the 2-party wet-signed BAK scan; cross-division Manager OPS gets 403
        $this->actingAs($this->managerOps)
            ->post(route('approvals.upload_signed', $bak), [
                'signed_file' => UploadedFile::fake()->create('bak-ops.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(403);

        $this->actingAs($this->asmanRev)
            ->post(route('approvals.upload_signed', $bak), [
                'signed_file' => UploadedFile::fake()->create('bak-ttd-asman.pdf', 110, 'application/pdf'),
            ])
            ->assertRedirect();
        $bak->refresh();
        $this->assertSame(Document::STATUS_PENDING_SIGNED_VERIFICATION, $bak->status);

        // KSPI rejects scan -> notifies uploader (Asman) & creator -> Staff re-uploads -> Admin confirms 1x -> approved (Closed)
        $this->actingAs($this->kspi)
            ->post(route('approvals.verify_signed', $bak), [
                'action'   => 'reject',
                'comments' => 'TTD pimpinan klien belum lengkap',
            ])
            ->assertRedirect();
        $bak->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $bak->status);
        $this->assertDatabaseHas('spi_notifications', [
            'user_id'       => $this->asmanRev->id,
            'title'         => 'Berkas TTD Basah Ditolak',
            'notifiable_id' => $bak->id,
        ]);

        $this->actingAs($this->staffBilling)
            ->post(route('approvals.upload_signed', $bak), [
                'signed_file' => UploadedFile::fake()->create('bak-ttd.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();
        $bak->refresh();
        $this->assertSame(Document::STATUS_PENDING_SIGNED_VERIFICATION, $bak->status);

        $this->actingAs($this->admin)
            ->post(route('approvals.verify_signed', $bak), ['action' => 'confirm']);
        $bak->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $bak->status);
    }

    public function test_monitoring_tl_direct_to_spi_upload_for_staff_asman_manager_and_auditor_only_verification(): void
    {
        $tlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();

        $items = [
            [
                'rows' => [
                    [
                        'lha'         => 'Temuan Piutang Billing',
                        'sebab'       => 'Rekonsiliasi telat',
                        'akibat'      => 'Selisih kas',
                        'rekomendasi' => 'Buat rekonsiliasi harian',
                        'pic_tl'      => $this->staffBilling->name,
                        'pic_email'   => $this->staffBilling->email,
                        'jatuh_tempo' => now()->addDays(14)->toDateString(),
                    ],
                ],
            ],
        ];

        $tlDoc = Document::create([
            'title'            => '01/MON-TL/2026',
            'document_type_id' => $tlType->id,
            'judul_dokumen'    => 'MONITORING DAN EVALUASI TINDAK LANJUT',
            'header_text'      => 'PT PEB',
            'content'          => json_encode($items),
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
        ]);

        // Auditor publishes Monitoring TL -> NO QR code, FollowUp generated
        $this->actingAs($this->auditor)
            ->post(route('approvals.submit', ['type' => 'document', 'id' => $tlDoc->id]))
            ->assertRedirect();

        $tlDoc->refresh();
        $this->assertSame(Document::STATUS_PENDING_KSPI, $tlDoc->status);
        $this->assertNull($tlDoc->qr_code_path_auditor);
        $followUp = $tlDoc->followUps()->firstOrFail();
        $this->assertSame('pending', $followUp->approval_status);

        // 1. Staff uploads & sends directly -> skips asman/manager -> pending_auditor
        $this->actingAs($this->staffBilling)
            ->post(route('auditee.upload-evidence', $followUp), [
                'files'         => [UploadedFile::fake()->create('bukti-staff.pdf', 80, 'application/pdf')],
                'submit_action' => 'send',
                'description'   => 'Bukti rekonsiliasi oleh Staff',
            ])
            ->assertRedirect();

        $followUp->refresh();
        $this->assertSame('pending_auditor', $followUp->approval_status);

        // Division Asman & Manager get visibility & informational notification
        $this->assertDatabaseHas('spi_notifications', [
            'user_id'         => $this->asmanRev->id,
            'title'           => 'Info Unggah Bukti Divisi',
            'notifiable_id'   => $followUp->id,
        ]);
        $this->assertDatabaseHas('spi_notifications', [
            'user_id'         => $this->managerKeu->id,
            'title'           => 'Info Unggah Bukti Divisi',
            'notifiable_id'   => $followUp->id,
        ]);
        $this->actingAs($this->asmanRev)->get(route('auditee.show', $followUp))
            ->assertStatus(200)->assertSee('bukti-staff.pdf');
        $this->actingAs($this->managerKeu)->get(route('auditee.show', $followUp))
            ->assertStatus(200)->assertSee('bukti-staff.pdf');
        $this->actingAs($this->managerOps)->get(route('auditee.show', $followUp))
            ->assertStatus(403);

        // KSPI CANNOT approve parent Monitoring TL before Auditor verifies the FollowUp!
        $kspiApproval = $tlDoc->approvals()->where('approval_level', 1)->whereNull('action')->firstOrFail();
        $this->actingAs($this->kspi)
            ->post(route('approvals.action', $kspiApproval), ['action' => 'approve'])
            ->assertSessionHasErrors();
        $tlDoc->refresh();
        $this->assertSame(Document::STATUS_PENDING_KSPI, $tlDoc->status);

        // 2. Auditor rejects FollowUp -> rejected -> Manager directly uploads & sends -> pending_auditor!
        $this->actingAs($this->auditor)
            ->post(route('auditee.reject-evidence', $followUp), ['notes' => 'Lampirkan berita acara'])
            ->assertRedirect();
        $followUp->refresh();
        $this->assertSame('rejected', $followUp->approval_status);

        $this->actingAs($this->managerKeu)
            ->post(route('auditee.upload-evidence', $followUp), [
                'files'         => [UploadedFile::fake()->create('bukti-manager.pdf', 90, 'application/pdf')],
                'submit_action' => 'send',
                'description'   => 'Perbaikan langsung oleh Manager',
            ])
            ->assertRedirect();
        $followUp->refresh();
        $this->assertSame('pending_auditor', $followUp->approval_status);

        // 3. Auditor verifies & approves FollowUp -> directly approved/closed (no KSPI per-item click!)
        $this->actingAs($this->auditor)
            ->post(route('auditee.approve-evidence', $followUp))
            ->assertRedirect();
        $followUp->refresh();
        $this->assertSame('approved', $followUp->approval_status);
        $this->assertSame('closed', $followUp->status);

        // 4. Now KSPI approves parent Monitoring TL 1x -> ready_for_signature (Option 2)
        $this->actingAs($this->kspi)
            ->post(route('approvals.action', $kspiApproval), ['action' => 'approve'])
            ->assertRedirect();
        $tlDoc->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $tlDoc->status);
        $this->assertNull($tlDoc->qr_code_path);

        // 5. Auditor uploads wet-signed scan -> KSPI confirms -> approved (Closed)
        $this->actingAs($this->auditor)
            ->post(route('approvals.upload_signed', $tlDoc), [
                'signed_file' => UploadedFile::fake()->create('mon-tl-signed.pdf', 150, 'application/pdf'),
            ]);
        $this->actingAs($this->kspi)
            ->post(route('approvals.verify_signed', $tlDoc), ['action' => 'confirm']);

        $tlDoc->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $tlDoc->status);
        $this->assertNotNull($tlDoc->approved_at);
    }

    public function test_asman_can_also_upload_and_submit_directly_to_spi(): void
    {
        $tlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $tlDoc = Document::create([
            'title'            => '02/MON-TL/2026',
            'document_type_id' => $tlType->id,
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_PENDING_KSPI,
        ]);

        $stDept = Department::where('code', 'ST_BS')->firstOrFail();
        $followUp = FollowUp::create([
            'document_id'           => $tlDoc->id,
            'auditee_department_id' => $stDept->id,
            'finding'               => 'Temuan Kas',
            'recommendation'        => 'Lampirkan BAST',
            'due_date'              => now()->addDays(7),
            'status'                => 'open',
            'approval_status'       => 'pending',
            'created_by'            => $this->auditor->id,
        ]);

        // Asman saves as draft, then submits directly to SPI
        $this->actingAs($this->asmanRev)
            ->post(route('auditee.upload-evidence', $followUp), [
                'files'         => [UploadedFile::fake()->create('draft-asman.pdf', 50, 'application/pdf')],
                'submit_action' => 'draft',
            ])
            ->assertRedirect();

        $followUp->refresh();
        $this->assertSame('pending', $followUp->approval_status);
        $this->assertSame(1, $followUp->evidences()->count());

        $this->actingAs($this->asmanRev)
            ->post(route('auditee.submit-evidence', $followUp))
            ->assertRedirect();

        $followUp->refresh();
        $this->assertSame('pending_auditor', $followUp->approval_status);
    }

    public function test_st_qa_follows_option_2_workflow_and_pdfs_have_no_qr_codes(): void
    {
        $stQaType = DocumentType::where('slug', 'st-qa')->firstOrFail();

        $qaDoc = Document::create([
            'title'            => '01/STQ/2026',
            'document_type_id' => $stQaType->id,
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
            'jabatan_direktur' => 'Direktur',
            'nama_direktur'    => 'Budi Direktur',
        ]);

        $this->actingAs($this->auditor)->post(route('approvals.submit', ['type' => 'document', 'id' => $qaDoc->id]));
        $kspiApproval = $qaDoc->approvals()->where('approval_level', 1)->whereNull('action')->firstOrFail();
        $this->actingAs($this->kspi)->post(route('approvals.action', $kspiApproval), ['action' => 'approve']);
        $dirApproval = $qaDoc->approvals()->where('approval_level', 2)->whereNull('action')->firstOrFail();
        $this->actingAs($this->direktur)->post(route('approvals.action', $dirApproval), ['action' => 'approve']);

        $qaDoc->refresh();
        $this->assertSame(Document::STATUS_READY_FOR_SIGNATURE, $qaDoc->status);
        $this->assertNull($qaDoc->qr_code_path);

        $this->actingAs($this->auditor)->get(route('other-activities.qa.show', $qaDoc))
            ->assertStatus(200)
            ->assertSee('Substansi Disetujui')
            ->assertDontSee('Bubuhkan Barcode');

        $this->actingAs($this->auditor)
            ->post(route('approvals.upload_signed', $qaDoc), [
                'signed_file' => UploadedFile::fake()->create('stq-signed.pdf', 100, 'application/pdf'),
            ]);
        $this->actingAs($this->kspi)
            ->post(route('approvals.verify_signed', $qaDoc), ['action' => 'confirm']);

        $qaDoc->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $qaDoc->status);
        $this->assertTrue($qaDoc->isDigitalFormWorkflow());

        // Check BAK & Monitoring TL PDFs do not render QR codes
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $bak = Document::create([
            'title'            => '02/FM-KONS/2026',
            'document_type_id' => $bakType->id,
            'created_by'       => $this->staffBilling->id,
            'status'           => Document::STATUS_READY_FOR_SIGNATURE,
        ]);
        $bakPdf = view('advisory.pdf.bak', ['document' => $bak])->render();
        $this->assertStringNotContainsString('QR Code', $bakPdf);

        $tlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $tl = Document::create([
            'title'            => '03/MON-TL/2026',
            'document_type_id' => $tlType->id,
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_READY_FOR_SIGNATURE,
        ]);
        $tlPdf = view('other-activities.tindak-lanjut.pdf', ['document' => $tl])->render();
        $this->assertStringNotContainsString('qr-img', $tlPdf);
        $this->assertStringNotContainsString('QR KSPI', $tlPdf);
    }

    public function test_role_guards_and_direct_upload_surat_tugas_and_auditee_search_scoping(): void
    {
        $stgType = DocumentType::where('slug', 'surat-tugas')->firstOrFail();
        $directStg = Document::create([
            'title'            => '002/STG/2026',
            'document_type_id' => $stgType->id,
            'audit_type'       => 'terjadwal',
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_DRAFT,
        ]);
        $directStg->attachments()->create([
            'uploaded_by' => $this->auditor->id,
            'file_name'   => 'stg-awal.pdf',
            'file_path'   => 'attachments/stg-awal.pdf',
            'file_type'   => 'application/pdf',
            'file_size'   => 1024,
            'category'    => DocumentAttachment::CATEGORY_SUPPORTING,
        ]);

        $this->assertFalse($directStg->isDigitalFormWorkflow());

        $this->actingAs($this->kspi)
            ->post(route('approvals.approve_direct', $directStg->id))
            ->assertRedirect();

        $directStg->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $directStg->status);
        $this->assertNull($directStg->qr_code_path);

        // Unauthorized guards: Staff cannot upload signed scan; Manager OPS cannot upload to ST_BS FollowUp; KSPI cannot approve individual FollowUp
        $digitalStg = Document::create([
            'title'            => '003/STG/2026',
            'document_type_id' => $stgType->id,
            'audit_type'       => 'terjadwal',
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_READY_FOR_SIGNATURE,
        ]);

        $this->actingAs($this->staffBilling)
            ->post(route('approvals.upload_signed', $digitalStg), [
                'signed_file' => UploadedFile::fake()->create('fake.pdf', 20, 'application/pdf'),
            ])
            ->assertStatus(403);

        // Pilihan A guard: Auditor cannot upload Auditee FollowUp evidence; Auditor only confirms/rejects
        $tlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $tlDoc = Document::create([
            'title'            => '04/MON-TL/2026',
            'document_type_id' => $tlType->id,
            'created_by'       => $this->auditor->id,
            'status'           => Document::STATUS_PENDING_KSPI,
        ]);
        $fu = FollowUp::create([
            'document_id'           => $tlDoc->id,
            'auditee_department_id' => $this->staffBilling->department_id,
            'finding'               => 'Temuan Cek Guard',
            'recommendation'        => 'Lampirkan scan 2 TTD',
            'due_date'              => now()->addDays(5),
            'status'                => 'in_progress',
            'approval_status'       => 'pending_auditor',
            'created_by'            => $this->auditor->id,
        ]);
        $this->actingAs($this->auditor)
            ->post(route('auditee.upload-evidence', $fu), [
                'files' => [UploadedFile::fake()->create('auditor-upload.pdf', 20, 'application/pdf')],
            ])
            ->assertStatus(403);

        $digitalStg->update(['status' => Document::STATUS_PENDING_SIGNED_VERIFICATION]);
        $this->actingAs($this->auditor)
            ->post(route('approvals.verify_signed', $digitalStg), ['action' => 'confirm'])
            ->assertStatus(403);

        // Auditee global search scoping on BAK
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        Document::create([
            'title'            => 'BAK-DIVISI-KEU-2026',
            'document_type_id' => $bakType->id,
            'created_by'       => $this->staffBilling->id,
            'department_id'    => $this->staffBilling->department_id,
            'status'           => Document::STATUS_DRAFT,
        ]);

        $searchKeu = $this->actingAs($this->managerKeu)
            ->getJson(route('dashboard.search', ['q' => 'BAK-DIVISI-KEU', 'module' => 'all']));
        $searchKeu->assertStatus(200)->assertJsonFragment(['nama' => 'BAK-DIVISI-KEU-2026']);

        $searchOps = $this->actingAs($this->managerOps)
            ->getJson(route('dashboard.search', ['q' => 'BAK-DIVISI-KEU', 'module' => 'all']));
        $searchOps->assertStatus(200)->assertJsonCount(0, 'results');
    }
}
