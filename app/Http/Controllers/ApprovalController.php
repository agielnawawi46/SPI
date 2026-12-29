<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\SpiNotification;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ApprovalController extends Controller
{
    /**
     * Submit a document for substantive approval (Option 2).
     */
    public function submit(Request $request, $type, $id)
    {
        if ($type !== 'document') {
            abort(404);
        }

        $document = Document::with(['documentType', 'creator'])->findOrFail($id);
        $user = Auth::user();

        $isAllowedSubmitter = $document->created_by === $user->id
            || $user->hasRole('admin')
            || ($document->documentType?->slug === 'bak' && $user->hasRole(['asman', 'manager']) && $document->belongsToUserDivision($user));

        if (!$isAllowedSubmitter) {
            abort(403, 'Unauthorized action.');
        }

        if (!in_array($document->status, [Document::STATUS_DRAFT, Document::STATUS_REVISED])) {
            return redirect()->back()->withErrors('Dokumen tidak dapat di-submit pada status ini.');
        }

        DB::transaction(function () use ($document, $user) {
            // Bypass approval if the document type doesn't require it (e.g. Kertas Kerja PKPT)
            if ($document->documentType && !$document->documentType->requires_approval) {
                $document->update([
                    'status'      => Document::STATUS_APPROVED,
                    'approved_at' => now(),
                ]);
                return;
            }

            $slug = $document->documentType?->slug;

            if ($slug === 'monitoring-tl') {
                $document->update([
                    'status' => Document::STATUS_PENDING_KSPI,
                ]);

                if (!$document->approvals()->where('approval_level', 0)->exists()) {
                    Approval::create([
                        'approvable_type' => Document::class,
                        'approvable_id'   => $document->id,
                        'approver_id'     => $user->id,
                        'approval_level'  => 0,
                        'approval_role'   => 'auditor',
                        'action'          => 'approve',
                        'comments'        => 'Dokumen disusun oleh Auditor. Tugas tindak lanjut diteruskan ke Auditee.',
                        'acted_at'        => now(),
                    ]);
                }

                // Generate FollowUp records immediately so each PIC division can upload evidence
                self::generateMonitoringFollowUps($document, $user->id);
            } else {
                $document->update(['status' => Document::STATUS_PENDING_KSPI]);
            }

            // Create pending approval for KSPI (Level 1) if not already pending
            if (!$document->approvals()->where('approval_level', 1)->whereNull('action')->exists()) {
                Approval::create([
                    'approvable_type' => Document::class,
                    'approvable_id'   => $document->id,
                    'approver_id'     => null,
                    'approval_level'  => 1,
                    'approval_role'   => 'kspi',
                    'action'          => null,
                ]);
            }

            // Notify KSPI and Admin users
            $kspiUsers = User::role('kspi')->get();
            $adminUsers = User::role('admin')->get();
            $usersToNotify = $kspiUsers->merge($adminUsers)->unique('id');

            $notifTitle = $slug === 'monitoring-tl'
                ? 'Monitoring Tindak Lanjut Dimulai'
                : 'Dokumen Menunggu Review Substansi';

            $notifMessage = $slug === 'monitoring-tl'
                ? 'Dokumen Monitoring TL "' . $document->title . '" telah diterbitkan ke PIC oleh ' . $user->name . ' dan menunggu penyelesaian bukti oleh Auditee serta verifikasi Auditor.'
                : 'Dokumen "' . $document->title . '" telah diajukan oleh ' . $user->name . ' dan menunggu review KSPI sebelum cetak TTD basah.';

            foreach ($usersToNotify as $userToNotify) {
                SpiNotification::create([
                    'user_id'          => $userToNotify->id,
                    'title'            => $notifTitle,
                    'message'          => $notifMessage,
                    'type'             => $slug === 'monitoring-tl' ? 'info' : 'approval',
                    'link'             => $this->resolveDocumentRoute($document),
                    'notifiable_type'  => Document::class,
                    'notifiable_id'    => $document->id,
                ]);
            }
        });

        $msg = $document->documentType?->slug === 'monitoring-tl'
            ? 'Dokumen berhasil diterbitkan dan tugas tindak lanjut telah dikirim ke masing-masing divisi PIC/Auditee.'
            : 'Dokumen berhasil dikirim untuk direview substansinya oleh KSPI.';

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Process substantive approval action (Approve / Reject for revision).
     * Approval sets status to ready_for_signature (Option 2) without generating QR codes.
     */
    public function action(Request $request, Approval $approval)
    {
        $request->validate([
            'action'            => 'required|in:approve,reject',
            'comments'          => $request->input('action') === 'reject' ? 'required|string' : 'nullable|string',
            'review_permohonan' => 'nullable|string',
            'kesimpulan'        => 'nullable|string',
            'alasan'            => 'nullable|string',
        ], [
            'comments.required' => 'Catatan revisi wajib diisi saat mengembalikan dokumen.',
        ]);

        $user = Auth::user();

        if (!$user->hasRole($approval->approval_role)) {
            abort(403, 'Anda tidak memiliki hak untuk melakukan persetujuan ini.');
        }

        if (!$approval->isPending()) {
            return redirect()->back()->withErrors('Persetujuan ini sudah diproses sebelumnya.');
        }

        // Monitoring Tindak Lanjut: KSPI hanya dapat approve dokumen induk jika SEMUA item FollowUp sudah Closed/Approved oleh Auditor (atau TDD)
        if ($approval->approval_level === 1 && $approval->approvable?->documentType?->slug === 'monitoring-tl' && $request->action === 'approve') {
            $tlDoc = $approval->approvable;
            $totalFollowUps = $tlDoc->followUps()->count();
            $verifiedFollowUps = $tlDoc->followUps()
                ->where(function ($q) {
                    $q->where('approval_status', 'approved')
                      ->orWhereIn('status', ['closed', 'tdd']);
                })->count();

            if ($totalFollowUps > 0 && $verifiedFollowUps < $totalFollowUps) {
                return redirect()->back()->withErrors(
                    "Persetujuan KSPI belum dapat dilakukan karena belum semua temuan selesai diverifikasi oleh Auditor SPI. Saat ini baru {$verifiedFollowUps} dari {$totalFollowUps} temuan yang berstatus Closed/TDD."
                );
            }
        }

        DB::transaction(function () use ($request, $approval, $user) {
            $approval->update([
                'approver_id' => $user->id,
                'action'      => $request->action,
                'comments'    => $request->comments,
                'acted_at'    => now(),
            ]);

            /** @var Document $model */
            $model = $approval->approvable;
            $model->loadMissing(['documentType', 'creator', 'auditeeUser']);
            $creator = $model->creator;
            $slug = $model->documentType?->slug;

            if ($request->action === 'reject') {
                $model->update(['status' => Document::STATUS_REVISED]);

                $recipients = collect([$creator])->filter();
                if ($slug === 'bak' && $model->auditeeUser) {
                    $recipients->push($model->auditeeUser);
                }

                foreach ($recipients->unique('id') as $recipient) {
                    SpiNotification::create([
                        'user_id'         => $recipient->id,
                        'title'           => 'Dokumen Perlu Direvisi',
                        'message'         => 'Dokumen "' . $model->title . '" dikembalikan oleh ' . $user->name . ($request->comments ? ': ' . $request->comments : '.'),
                        'type'            => 'revision',
                        'link'            => $this->resolveDocumentRoute($model),
                        'notifiable_type' => Document::class,
                        'notifiable_id'   => $model->id,
                    ]);
                }
                return;
            }

            // Approve action -> substantive check complete or escalated
            if ($approval->approval_level === 1) {
                if ($slug === 'bak') {
                    // BAK (Pilihan B): setelah KSPI review & setuju, langsung masuk status siap cetak & TTD basah (KSPI + Pimpinan Klien)
                    $model->update([
                        'status'            => Document::STATUS_READY_FOR_SIGNATURE,
                        'review_permohonan' => $request->input('review_permohonan', $model->review_permohonan),
                        'kesimpulan'        => $request->input('kesimpulan', 'Terima (dilanjutkan)'),
                        'alasan'            => $request->input('alasan', $model->alasan),
                    ]);

                    $usersToNotify = collect([$creator, $model->auditeeUser])
                        ->merge(User::role(['auditor', 'admin'])->get())
                        ->filter()
                        ->unique('id');

                    foreach ($usersToNotify as $userToNotify) {
                        SpiNotification::create([
                            'user_id'         => $userToNotify->id,
                            'title'           => 'BAK Siap Cetak & TTD Basah',
                            'message'         => 'Substansi BAK "' . $model->title . '" telah disetujui KSPI. Silakan cetak PDF untuk tanda tangan basah KSPI & Pimpinan Klien, lalu unggah hasil scan.',
                            'type'            => 'info',
                            'link'            => $this->resolveDocumentRoute($model),
                            'notifiable_type' => Document::class,
                            'notifiable_id'   => $model->id,
                        ]);
                    }
                } elseif ($slug === 'monitoring-tl') {
                    // Monitoring TL: setelah KSPI setuju, siap cetak & TTD basah (Auditor + KSPI)
                    $model->update([
                        'status'         => Document::STATUS_READY_FOR_SIGNATURE,
                        'all_pic_closed' => true,
                    ]);

                    $usersToNotify = collect([$creator])
                        ->merge(User::role(['auditor', 'admin'])->get())
                        ->filter()
                        ->unique('id');

                    foreach ($usersToNotify as $userToNotify) {
                        SpiNotification::create([
                            'user_id'         => $userToNotify->id,
                            'title'           => 'Monitoring TL Siap Cetak & TTD Basah',
                            'message'         => 'Dokumen Monitoring TL "' . $model->title . '" telah disetujui KSPI. Silakan cetak PDF untuk tanda tangan basah Auditor & KSPI, lalu unggah hasil scan.',
                            'type'            => 'info',
                            'link'            => $this->resolveDocumentRoute($model),
                            'notifiable_type' => Document::class,
                            'notifiable_id'   => $model->id,
                        ]);
                    }
                } else {
                    // Surat Tugas / ST QA / Laporan Kinerja: KSPI approved -> teruskan ke Direktur
                    $model->update(['status' => Document::STATUS_PENDING_DIREKTUR]);

                    Approval::create([
                        'approvable_type' => get_class($model),
                        'approvable_id'   => $model->id,
                        'approver_id'     => null,
                        'approval_level'  => 2,
                        'approval_role'   => 'direktur',
                        'action'          => null,
                    ]);

                    $direkturUsers = User::role('direktur')->get();
                    $adminUsers = User::role('admin')->get();
                    $usersToNotify = $direkturUsers->merge($adminUsers)->unique('id');

                    foreach ($usersToNotify as $userToNotify) {
                        SpiNotification::create([
                            'user_id'         => $userToNotify->id,
                            'title'           => 'Dokumen Menunggu Review Direktur',
                            'message'         => 'Dokumen "' . $model->title . '" telah disetujui KSPI dan menunggu persetujuan substansi Direktur sebelum dicetak.',
                            'type'            => 'approval',
                            'link'            => $this->resolveDocumentRoute($model),
                            'notifiable_type' => Document::class,
                            'notifiable_id'   => $model->id,
                        ]);
                    }

                    if ($creator) {
                        SpiNotification::create([
                            'user_id'         => $creator->id,
                            'title'           => 'Dokumen Disetujui KSPI',
                            'message'         => 'Dokumen "' . $model->title . '" telah disetujui KSPI dan diteruskan ke Direktur.',
                            'type'            => 'info',
                            'link'            => $this->resolveDocumentRoute($model),
                            'notifiable_type' => Document::class,
                            'notifiable_id'   => $model->id,
                        ]);
                    }
                }
            } elseif ($approval->approval_level === 2) {
                // Direktur menyetujui substansi -> siap cetak & TTD basah (tanpa QR code)
                $model->update([
                    'status' => Document::STATUS_READY_FOR_SIGNATURE,
                ]);

                $usersToNotify = collect([$creator])
                    ->merge(User::role(['auditor', 'admin'])->get())
                    ->filter()
                    ->unique('id');

                foreach ($usersToNotify as $userToNotify) {
                    SpiNotification::create([
                        'user_id'         => $userToNotify->id,
                        'title'           => 'Dokumen Siap Cetak & TTD Basah',
                        'message'         => 'Substansi dokumen "' . $model->title . '" telah disetujui Direktur. Silakan cetak PDF untuk tanda tangan basah dan unggah hasil scan.',
                        'type'            => 'info',
                        'link'            => $this->resolveDocumentRoute($model),
                        'notifiable_type' => Document::class,
                        'notifiable_id'   => $model->id,
                    ]);
                }
            }
        });

        $message = $request->action === 'approve'
            ? 'Persetujuan substansi berhasil disimpan.'
            : 'Dokumen dikembalikan untuk direvisi.';

        return redirect()->back()->with('success', $message);
    }

    /**
     * Authorized party (SPI, or Auditee division for BAK) uploads the scanned wet-signed PDF
     * when status is ready_for_signature.
     */
    public function uploadSignedDocument(Request $request, Document $document)
    {
        $user = Auth::user();
        if (!$document->canUploadSignedDocument($user)) {
            abort(403, 'Anda tidak memiliki hak akses atau status dokumen tidak mengizinkan unggah berkas TTD basah.');
        }

        $request->validate([
            'signed_file' => 'required|file|mimes:pdf,png,jpg,jpeg',
            'notes'       => 'nullable|string|max:1000',
        ], [
            'signed_file.required' => 'Berkas hasil scan tanda tangan basah wajib dipilih.',
            'signed_file.mimes'    => 'Format berkas harus berupa PDF atau gambar (PNG/JPG).',
        ]);

        DB::transaction(function () use ($request, $document, $user) {
            // Remove previous unverified signed_document scans so only the latest scan is reviewed
            foreach ($document->signedDocuments as $oldSigned) {
                DocumentStorage::delete($oldSigned->file_path);
                DocumentStorage::delete($oldSigned->pdf_path);
                $oldSigned->delete();
            }

            $file = $request->file('signed_file');
            $originalName = DocumentStorage::sanitizeFileName($file->getClientOriginalName(), 'scan-ttd.pdf');
            $subDir = 'signed_documents/' . date('Y/m');
            $path = DocumentStorage::storeUploaded($file, $subDir);

            $document->attachments()->create([
                'uploaded_by' => $user->id,
                'file_name'   => $originalName,
                'file_path'   => $path,
                'pdf_path'    => null,
                'file_type'   => $file->getClientMimeType(),
                'file_size'   => $file->getSize(),
                'description' => $request->input('notes') ?: 'Berkas Resmi Bertanda Tangan Basah',
                'category'    => DocumentAttachment::CATEGORY_SIGNED_DOCUMENT,
            ]);

            $document->update([
                'status'                => Document::STATUS_PENDING_SIGNED_VERIFICATION,
                'signed_rejection_note' => null,
            ]);

            // Notify KSPI and Admin for 1-click confirmation
            $verifiers = User::role('kspi')->get()->merge(User::role('admin')->get())->unique('id');
            foreach ($verifiers as $verifier) {
                SpiNotification::create([
                    'user_id'         => $verifier->id,
                    'title'           => 'Konfirmasi Berkas TTD Basah',
                    'message'         => 'Berkas scan tanda tangan basah untuk "' . $document->title . '" telah diunggah oleh ' . $user->name . ' dan menunggu konfirmasi Anda.',
                    'type'            => 'approval',
                    'link'            => $this->resolveDocumentRoute($document),
                    'notifiable_type' => Document::class,
                    'notifiable_id'   => $document->id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Berkas bertanda tangan basah berhasil diunggah. Menunggu konfirmasi dari KSPI/Admin.');
    }

    /**
     * KSPI / Admin confirms (or rejects) the uploaded wet-signed scan PDF.
     */
    public function verifySignedDocument(Request $request, Document $document)
    {
        $user = Auth::user();
        if (!$document->canVerifySignedDocument($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengonfirmasi berkas ini.');
        }

        $request->validate([
            'action'   => 'required|in:confirm,reject',
            'comments' => $request->input('action') === 'reject' ? 'required|string' : 'nullable|string',
        ], [
            'comments.required' => 'Alasan penolakan berkas wajib diisi agar pengunggah dapat memperbaikinya.',
        ]);

        if ($request->action === 'confirm' && $document->signedDocuments()->count() === 0) {
            return redirect()->back()->withErrors('Berkas scan tanda tangan basah belum ditemukan.');
        }

        DB::transaction(function () use ($request, $document, $user) {
            $document->loadMissing(['documentType', 'creator', 'auditeeUser']);

            Approval::create([
                'approvable_type' => Document::class,
                'approvable_id'   => $document->id,
                'approver_id'     => $user->id,
                'approval_level'  => 3,
                'approval_role'   => 'verifikasi_ttd',
                'action'          => $request->action === 'confirm' ? 'approve' : 'reject',
                'comments'        => $request->comments,
                'acted_at'        => now(),
            ]);

            if ($request->action === 'confirm') {
                $document->update([
                    'status'                => Document::STATUS_APPROVED,
                    'approved_at'           => now(),
                    'signed_rejection_note' => null,
                ]);

                $recipients = collect([$document->creator, $document->auditeeUser])
                    ->merge(User::role(['auditor', 'admin'])->get())
                    ->filter()
                    ->unique('id');

                foreach ($recipients as $recipient) {
                    SpiNotification::create([
                        'user_id'         => $recipient->id,
                        'title'           => 'Dokumen Resmi Closed',
                        'message'         => 'Berkas tanda tangan basah untuk "' . $document->title . '" telah dikonfirmasi oleh ' . $user->name . '. Dokumen kini resmi berstatus Closed.',
                        'type'            => 'success',
                        'link'            => $this->resolveDocumentRoute($document),
                        'notifiable_type' => Document::class,
                        'notifiable_id'   => $document->id,
                    ]);
                }
            } else {
                $document->update([
                    'status'                => Document::STATUS_READY_FOR_SIGNATURE,
                    'signed_rejection_note' => $request->comments,
                ]);

                $uploaderIds = $document->signedDocuments()->pluck('uploaded_by')->filter()->all();
                $uploaders = !empty($uploaderIds) ? User::whereIn('id', $uploaderIds)->get() : collect();

                $recipients = collect([$document->creator, $document->auditeeUser])
                    ->merge(User::role(['auditor'])->get())
                    ->merge($uploaders)
                    ->filter()
                    ->unique('id');

                foreach ($recipients as $recipient) {
                    SpiNotification::create([
                        'user_id'         => $recipient->id,
                        'title'           => 'Berkas TTD Basah Ditolak',
                        'message'         => 'Berkas scan TTD basah "' . $document->title . '" ditolak oleh ' . $user->name . ': ' . $request->comments,
                        'type'            => 'revision',
                        'link'            => $this->resolveDocumentRoute($document),
                        'notifiable_type' => Document::class,
                        'notifiable_id'   => $document->id,
                    ]);
                }
            }
        });

        $msg = $request->action === 'confirm'
            ? 'Berkas TTD basah dikonfirmasi. Dokumen kini resmi berstatus Closed.'
            : 'Berkas scan ditolak dan dikembalikan ke tahap unggah TTD basah.';

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Direct approval for uploaded-archive documents that did not go through digital form approval.
     */
    public function approveDirect(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $user = Auth::user();

        if (!$user->hasRole('kspi') && !$user->hasRole('admin')) {
            abort(403, 'Anda tidak memiliki hak untuk melakukan pengesahan langsung.');
        }

        if (!in_array($document->status, [Document::STATUS_DRAFT, Document::STATUS_REVISED, Document::STATUS_PENDING_KSPI])) {
            return redirect()->back()->withErrors('Dokumen tidak dapat disahkan pada status ini.');
        }

        DB::transaction(function () use ($document, $user) {
            $document->update([
                'status'      => Document::STATUS_APPROVED,
                'approved_at' => now(),
            ]);

            Approval::create([
                'approvable_type' => Document::class,
                'approvable_id'   => $document->id,
                'approver_id'     => $user->id,
                'approval_level'  => 1,
                'approval_role'   => 'kspi',
                'action'          => 'approve',
                'comments'        => 'Disahkan secara langsung sebagai arsip resmi oleh ' . $user->name,
                'acted_at'        => now(),
            ]);

            $adminUsers = User::role('admin')->get();
            foreach ($adminUsers as $admin) {
                SpiNotification::create([
                    'user_id'         => $admin->id,
                    'title'           => 'Dokumen Resmi Disetujui',
                    'message'         => 'Dokumen "' . $document->title . '" telah disahkan secara langsung oleh ' . $user->name,
                    'type'            => 'success',
                    'link'            => $this->resolveDocumentRoute($document),
                    'notifiable_type' => Document::class,
                    'notifiable_id'   => $document->id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Dokumen berhasil disahkan secara langsung.');
    }

    /**
     * Resolve the correct show route for a document based on its document type module.
     */
    protected function resolveDocumentRoute(Document $document): string
    {
        $document->loadMissing('documentType');
        $module = $document->documentType?->module ?? '';
        $slug   = $document->documentType?->slug ?? '';

        return match ($module) {
            'assurance'     => route('assurance.show', $document),
            'advisory'      => route('advisory.show', $document),
            'tindak-lanjut' => route('other-activities.tl.show', $document),
            'qa'            => route('other-activities.qa.show', $document),
            'pendamping'    => route('other-activities.pendamping.index'),
            'report'        => route('performance-reports.show', $document),
            'pkpt'          => $slug === 'kertas-kerja-pkpt' && $document->pkpt_id
                                ? route('pkpt.kertas-kerja', $document->pkpt_id)
                                : route('pkpt.show', $document->pkpt_id ?? $document->id),
            default         => route('dashboard'),
        };
    }

    /**
     * Generate FollowUp records from Document Monitoring Tindak Lanjut content.
     */
    public static function generateMonitoringFollowUps(Document $document, $creatorId = null): void
    {
        if ($document->followUps()->count() > 0) {
            return;
        }

        $creatorId = $creatorId ?? $document->created_by ?? Auth::id() ?? 1;
        $items = json_decode($document->content, true);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $group) {
            if (isset($group['rows']) && is_array($group['rows'])) {
                foreach ($group['rows'] as $row) {
                    if (!empty(trim($row['lha'] ?? ''))) {
                        $email = strtolower(trim($row['pic_email'] ?? ''));
                        $auditeeUser = null;
                        if (!empty($email)) {
                            $auditeeUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();
                        }

                        $dueDate = !empty($row['jatuh_tempo']) ? \Carbon\Carbon::parse($row['jatuh_tempo']) : now()->addDays(7);
                        $defaultDeptId = $auditeeUser ? ($auditeeUser->department_id ?? 1) : ($document->creator->department_id ?? 1);

                        $followUp = \App\Models\FollowUp::create([
                            'document_id'           => $document->id,
                            'auditee_department_id' => $defaultDeptId,
                            'finding'               => $row['lha'] ?? '',
                            'sebab'                 => $row['sebab'] ?? null,
                            'akibat'                => $row['akibat'] ?? null,
                            'recommendation'        => $row['rekomendasi'] ?? '',
                            'evaluasi_tl'           => $row['evaluasi_tl'] ?? null,
                            'due_date'              => $dueDate,
                            'status'                => 'open',
                            'assigned_to'           => $auditeeUser ? $auditeeUser->id : null,
                            'pic_name'              => $row['pic_tl'] ?? null,
                            'pic_email'             => $row['pic_email'] ?? null,
                            'approval_status'       => 'pending',
                            'created_by'            => $creatorId,
                        ]);

                        $dept = \App\Models\Department::find($defaultDeptId);
                        $parentDeptIds = $dept ? $dept->getAllParentIds() : [$defaultDeptId];
                        $managers = User::role(['manager', 'asman'])->whereIn('department_id', $parentDeptIds)->get();
                        $recipients = collect();
                        if ($auditeeUser) {
                            $recipients->push($auditeeUser);
                        }
                        $recipients = $recipients->merge($managers)->unique('id');

                        foreach ($recipients as $recipient) {
                            SpiNotification::create([
                                'user_id'         => $recipient->id,
                                'title'           => 'Tugas Tindak Lanjut Baru',
                                'message'         => 'Ada tugas unggah bukti tindak lanjut baru: ' . \Illuminate\Support\Str::limit($followUp->finding, 50),
                                'type'            => 'warning',
                                'link'            => route('auditee.show', $followUp),
                                'notifiable_type' => \App\Models\FollowUp::class,
                                'notifiable_id'   => $followUp->id,
                            ]);
                        }
                    }
                }
            }
        }
    }
}
