<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Pkpt;
use App\Models\PkptItem;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DetailHeaderLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $komisaris;
    private Department $keuDept;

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

        $this->keuDept = Department::where('code', 'KEU')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Administrator SPI',
            'email' => 'admin.layout@peb.co.id',
            'nip' => 'ADM-101',
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->komisaris = User::create([
            'name' => 'Komisaris SPI',
            'email' => 'komisaris.layout@peb.co.id',
            'nip' => 'KOM-101',
            'is_active' => true,
        ]);
        $this->komisaris->assignRole('komisaris');
    }

    public function test_all_seven_detail_pages_render_unified_header_without_duplicate_submit_card(): void
    {
        $stType = DocumentType::where('slug', 'surat-tugas')->firstOrFail();
        $bakType = DocumentType::where('slug', 'bak')->firstOrFail();
        $stQaType = DocumentType::where('slug', 'st-qa')->firstOrFail();
        $mtlType = DocumentType::where('slug', 'monitoring-tl')->firstOrFail();
        $lapType = DocumentType::where('slug', 'laporan-kinerja')->firstOrFail();

        $stDoc = Document::create([
            'document_type_id' => $stType->id,
            'created_by' => $this->admin->id,
            'title' => 'NO. XX.STA/XX/SPI-PEB/20XX',
            'audit_type' => 'terjadwal',
            'status' => Document::STATUS_DRAFT,
            'tim_audit' => [],
        ]);

        $bakDoc = Document::create([
            'document_type_id' => $bakType->id,
            'created_by' => $this->admin->id,
            'department_id' => $this->keuDept->id,
            'title' => 'NO. 01/BAK/SPI-PEB/2026',
            'audit_type' => 'advisory',
            'status' => Document::STATUS_DRAFT,
        ]);

        $qaDoc = Document::create([
            'document_type_id' => $stQaType->id,
            'created_by' => $this->admin->id,
            'title' => 'NO. 01/ST-QA/SPI-PEB/2026',
            'audit_type' => 'qa',
            'status' => Document::STATUS_DRAFT,
            'tim_audit' => [],
        ]);

        $mtlDoc = Document::create([
            'document_type_id' => $mtlType->id,
            'created_by' => $this->admin->id,
            'title' => 'NO. 01/MTL/SPI-PEB/2026',
            'audit_type' => 'tindak_lanjut',
            'status' => Document::STATUS_DRAFT,
            'content' => json_encode([]),
        ]);

        $reportDoc = Document::create([
            'document_type_id' => $lapType->id,
            'created_by' => $this->admin->id,
            'title' => 'Laporan Kinerja Desember 2026',
            'audit_type' => 'report',
            'status' => Document::STATUS_DRAFT,
            'report_month' => 12,
            'report_year' => 2026,
        ]);

        $pkpt = Pkpt::create([
            'title' => 'PKPT Tahun 2026',
            'period_year' => 2026,
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        $pkptItem = PkptItem::create([
            'pkpt_id' => $pkpt->id,
            'audit_object' => 'Audit Keuangan & Perpajakan',
            'audit_type' => 'terjadwal',
            'auditee_department_id' => $this->keuDept->id,
        ]);

        // 1. Assurance (Surat Tugas Digital Draft)
        $this->actingAs($this->admin)
            ->get(route('assurance.show', $stDoc))
            ->assertStatus(200)
            ->assertSee('NO. XX.STA/XX/SPI-PEB/20XX')
            ->assertSee('Export PDF')
            ->assertSee('Edit')
            ->assertSee('Hapus')
            ->assertSee('Kembali')
            ->assertSee('Kirim ke KSPI')
            ->assertDontSee('Kirim untuk Direview')
            ->assertDontSee('&lt;a ', false)
            ->assertDontSee('&lt;button ', false);

        // 2. Advisory (BAK Draft)
        $this->actingAs($this->admin)
            ->get(route('advisory.show', $bakDoc))
            ->assertStatus(200)
            ->assertSee('NO. 01/BAK/SPI-PEB/2026')
            ->assertSee('Export PDF')
            ->assertSee('Kirim ke KSPI')
            ->assertDontSee('Kirim untuk Direview KSPI')
            ->assertDontSee('&lt;a ', false);

        // 3. Quality Assurance (ST QA Draft)
        $this->actingAs($this->admin)
            ->get(route('other-activities.qa.show', $qaDoc))
            ->assertStatus(200)
            ->assertSee('NO. 01/ST-QA/SPI-PEB/2026')
            ->assertSee('Export PDF')
            ->assertSee('Kirim ke KSPI')
            ->assertDontSee('Kirim untuk Direview')
            ->assertDontSee('&lt;a ', false);

        // 4. Monitoring Tindak Lanjut (Draft)
        $this->actingAs($this->admin)
            ->get(route('other-activities.tl.show', $mtlDoc))
            ->assertStatus(200)
            ->assertSee('NO. 01/MTL/SPI-PEB/2026')
            ->assertSee('Terbitkan &amp; Teruskan ke Auditee', false)
            ->assertDontSee('Terbitkan &amp; Teruskan Penugasan ke Auditee', false)
            ->assertDontSee('&lt;a ', false);

        // 5. Laporan Kinerja (Draft)
        $this->actingAs($this->admin)
            ->get(route('performance-reports.show', $reportDoc))
            ->assertStatus(200)
            ->assertSee('Laporan Kinerja Desember 2026')
            ->assertSee('Edit Lampiran')
            ->assertSee('Kirim ke KSPI')
            ->assertDontSee('Kirim untuk Direview')
            ->assertDontSee('&lt;a ', false);

        // 6. PKPT Detail
        $this->actingAs($this->admin)
            ->get(route('pkpt.show', $pkpt))
            ->assertStatus(200)
            ->assertSee('PKPT Tahun 2026')
            ->assertSee('Edit')
            ->assertSee('Hapus')
            ->assertSee('Kembali')
            ->assertDontSee('&lt;a ', false);

        // 7. PKPT Lainnya Detail
        $this->actingAs($this->admin)
            ->get(route('pkpt.lainnya.show', $pkptItem))
            ->assertStatus(200)
            ->assertSee('Audit Keuangan &amp; Perpajakan', false)
            ->assertSee('Edit')
            ->assertSee('Kembali')
            ->assertDontSee('&lt;a ', false);

        // Read-only viewer (Komisaris) on Laporan Kinerja renders clean header with no empty action toolbar
        $this->actingAs($this->komisaris)
            ->get(route('performance-reports.show', $reportDoc))
            ->assertStatus(200)
            ->assertSee('Laporan Kinerja Desember 2026')
            ->assertDontSee('Edit Lampiran')
            ->assertDontSee('Kirim ke KSPI');

        // Approved digital/report documents render unified single approval+archive card (no side-by-side 2 cards)
        foreach ([$stDoc, $bakDoc, $qaDoc, $mtlDoc, $reportDoc] as $doc) {
            $doc->update(['status' => Document::STATUS_APPROVED, 'approved_at' => now()]);
            \App\Models\Approval::create([
                'approvable_type' => Document::class,
                'approvable_id' => $doc->id,
                'approval_level' => 1,
                'approval_role' => 'kspi',
                'approver_id' => $this->admin->id,
                'action' => 'approve',
                'acted_at' => now(),
                'comments' => 'Disahkan secara langsung sebagai arsip resmi oleh Administrator SPI',
            ]);
        }

        foreach ([
            route('assurance.show', $stDoc),
            route('advisory.show', $bakDoc),
            route('other-activities.qa.show', $qaDoc),
            route('other-activities.tl.show', $mtlDoc),
            route('performance-reports.show', $reportDoc),
        ] as $approvedUrl) {
            $this->actingAs($this->admin)
                ->get($approvedUrl)
                ->assertStatus(200)
                ->assertSee('Riwayat Persetujuan')
                ->assertSee('Arsip Resmi (Closed)')
                ->assertDontSee('Dokumen Resmi Disahkan &bull;', false)
                ->assertDontSee('Disahkan secara langsung sebagai arsip resmi')
                ->assertDontSee('lg:grid-cols-3');
        }

        // Upload-only Assurance (KKA) integrates status strip into the document card
        $kkaType = DocumentType::where('slug', 'kertas-kerja-audit')->firstOrFail();
        $kkaDoc = Document::create([
            'document_type_id' => $kkaType->id,
            'created_by' => $this->admin->id,
            'title' => 'KKA Audit Operasional',
            'audit_type' => 'terjadwal',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('assurance.show', $kkaDoc))
            ->assertStatus(200)
            ->assertSee('Dokumen Telah Disahkan')
            ->assertSee('Dokumen Resmi Kertas Kerja Audit');

        // Signed PDF attachment integrates into the unified approval+archive card
        \App\Models\DocumentAttachment::create([
            'document_id' => $stDoc->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'st-signed-final.pdf',
            'file_path' => 'signed_documents/st-signed-final.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 12345,
            'category' => \App\Models\DocumentAttachment::CATEGORY_SIGNED_DOCUMENT,
        ]);

        $this->actingAs($this->admin)
            ->get(route('assurance.show', $stDoc))
            ->assertStatus(200)
            ->assertSee('TTD Basah Terkonfirmasi')
            ->assertSee('Dokumen Resmi Bertanda Tangan Basah')
            ->assertSee('st-signed-final.pdf');
    }
}
