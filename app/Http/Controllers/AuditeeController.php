<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\FollowUpEvidence;
use App\Models\SpiNotification;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuditeeController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        // Auto-sync: Pastikan dokumen monitoring-tl yang sudah diterbitkan memiliki data follow_ups
        $unsyncedDocs = Document::whereHas('documentType', fn($q) => $q->where('slug', 'monitoring-tl'))
            ->whereIn('status', [
                Document::STATUS_PENDING_KSPI,
                Document::STATUS_READY_FOR_SIGNATURE,
                Document::STATUS_PENDING_SIGNED_VERIFICATION,
                Document::STATUS_APPROVED,
            ])
            ->doesntHave('followUps')
            ->get();

        foreach ($unsyncedDocs as $doc) {
            ApprovalController::generateMonitoringFollowUps($doc);
        }

        $query = FollowUp::with(['document.documentType', 'auditeeDepartment'])->withCount('evidences')
            ->when($user->hasRole(['manager', 'asman', 'staff']), function ($q) use ($user) {
                abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen. Hubungi administrator.');
                $q->visibleToAuditee($user);
            });

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('finding', 'like', "%{$search}%")
                  ->orWhere('recommendation', 'like', "%{$search}%");
            });
        }

        $followUps = $query->orderBy('due_date')->paginate(10);
        $stats = [
            'open'        => $followUps->where('status', 'open')->count(),
            'in_progress' => $followUps->where('status', 'in_progress')->count(),
            'completed'   => $followUps->where('status', 'closed')->count(),
            'overdue'     => $followUps->where('status', 'overdue')->count(),
        ];

        return view('auditee.index', compact('followUps', 'stats'));
    }

    public function show(FollowUp $followUp)
    {
        $user = Auth::user();

        if ($user->hasRole(['manager', 'asman', 'staff'])) {
            abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen. Hubungi administrator.');
            abort_if(!$followUp->canBeAccessedByAuditee($user), 403);
        }

        $followUp->load(['document.documentType', 'evidences.uploader', 'approvals.approver', 'auditeeDepartment']);
        return view('auditee.show', compact('followUp'));
    }

    public function uploadEvidence(Request $request, FollowUp $followUp)
    {
        $user = Auth::user();

        $isAuditeeRole = $user->hasRole(['manager', 'asman', 'staff']);
        $canUpload = ($isAuditeeRole || $user->hasRole('admin'))
            && in_array($followUp->approval_status, ['pending', 'rejected']);

        if (!$canUpload) {
            abort(403, 'Status saat ini (' . $followUp->approval_status . ') tidak mengizinkan unggah bukti.');
        }

        if ($isAuditeeRole) {
            abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen. Hubungi administrator.');
            abort_if(!$followUp->canBeAccessedByAuditee($user), 403, 'Anda tidak memiliki akses ke tindak lanjut ini.');
        }

        $request->validate([
            'files'         => 'nullable|array',
            'files.*'       => 'file|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg',
            'file'          => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg',
            'description'   => 'nullable|string',
            'submit_action' => 'nullable|in:draft,send',
        ]);

        $rawFiles = $request->file('files') ?? $request->file('file');
        if (!$rawFiles) {
            return back()->withErrors(['files' => 'Berkas bukti wajib diunggah.'])->withInput();
        }

        $files = is_array($rawFiles) ? $rawFiles : [$rawFiles];
        $savedCount = 0;

        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            $originalName = DocumentStorage::sanitizeFileName($file->getClientOriginalName(), 'bukti');
            $path = DocumentStorage::storeUploaded($file, 'evidences');

            $followUp->evidences()->create([
                'uploaded_by' => Auth::id(),
                'file_name'   => $originalName,
                'file_path'   => $path,
                'pdf_path'    => null,
                'file_type'   => $file->getClientMimeType(),
                'file_size'   => $file->getSize(),
                'description' => $request->description,
            ]);
            $savedCount++;
        }

        $submitAction = $request->input('submit_action', 'send');

        if ($submitAction === 'send' && ($isAuditeeRole || $user->hasRole('admin')) && in_array($followUp->approval_status, ['pending', 'rejected'])) {
            $followUp->update([
                'status'          => 'in_progress',
                'approval_status' => 'pending_auditor',
                'notes'           => null,
            ]);

            $this->notifyAfterEvidenceSubmission($followUp, $user);

            return redirect()->back()->with('success', "{$savedCount} berkas tindak lanjut berhasil diunggah dan dikirim ke pihak SPI untuk dikonfirmasi.");
        }

        $followUp->update(['status' => 'in_progress']);

        return redirect()->back()->with('success', "{$savedCount} berkas bukti berhasil diunggah (Disimpan sebagai Draf).");
    }

    public function submitEvidence(Request $request, FollowUp $followUp)
    {
        $user = Auth::user();
        $isAuditeeRole = $user->hasRole(['manager', 'asman', 'staff']);

        if (!$isAuditeeRole && !$user->hasRole('admin')) {
            abort(403);
        }

        if ($isAuditeeRole) {
            abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen.');
            abort_if(!$followUp->canBeAccessedByAuditee($user), 403);
        }

        if (!in_array($followUp->approval_status, ['pending', 'rejected'])) {
            return redirect()->back()->withErrors('Bukti sudah dikirim dan sedang dalam tahap verifikasi SPI.');
        }

        if ($followUp->evidences()->count() === 0) {
            return redirect()->back()->withErrors('Anda harus mengunggah setidaknya satu file bukti sebelum mengirim tindak lanjut.');
        }

        $followUp->update([
            'status'          => 'in_progress',
            'approval_status' => 'pending_auditor',
            'notes'           => null,
        ]);

        $this->notifyAfterEvidenceSubmission($followUp, $user);

        return redirect()->back()->with('success', 'Berkas tindak lanjut berhasil dikirim ke pihak SPI untuk dikonfirmasi.');
    }

    public function deleteEvidence(Request $request, FollowUpEvidence $evidence)
    {
        $user = Auth::user();
        $isAuditeeRole = $user->hasRole(['manager', 'asman', 'staff']);

        if (!$isAuditeeRole && !$user->hasRole('admin')) {
            abort(403);
        }

        $followUp = $evidence->followUp;
        if ($isAuditeeRole) {
            abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen.');
            abort_if(!$followUp->canBeAccessedByAuditee($user), 403);
        }

        if (!in_array($followUp->approval_status, ['pending', 'rejected'])) {
            return redirect()->back()->withErrors('Anda tidak dapat menghapus bukti karena status saat ini tidak mengizinkan perubahan.');
        }

        DocumentStorage::delete($evidence->file_path);
        DocumentStorage::delete($evidence->pdf_path);
        $evidence->delete();

        return redirect()->back()->with('success', 'File bukti berhasil dihapus.');
    }

    /**
     * Authorize viewing or downloading an auditee follow-up evidence file.
     */
    protected function authorizeEvidenceRead(FollowUpEvidence $evidence): FollowUp
    {
        $followUp = $evidence->followUp;
        abort_if(!$followUp, 404);

        $user = Auth::user();
        if ($user->hasRole(['admin', 'kspi', 'auditor', 'direktur', 'komisaris'])) {
            return $followUp;
        }

        if ($user->hasRole(['manager', 'asman', 'staff'])) {
            abort_if(!$user->department_id, 403, 'Akun Anda belum ditetapkan ke departemen.');
            abort_if(!$followUp->canBeAccessedByAuditee($user), 403, 'Anda tidak memiliki hak akses ke berkas bukti ini.');
            return $followUp;
        }

        abort(403);
    }

    public function viewEvidence(FollowUpEvidence $evidence)
    {
        $this->authorizeEvidenceRead($evidence);

        $hasPdf = $evidence->pdf_path && DocumentStorage::exists($evidence->pdf_path);
        $filePath = $hasPdf ? $evidence->pdf_path : $evidence->file_path;
        $baseName = $evidence->file_name ?: basename((string) $evidence->file_path);
        $fileName = $hasPdf ? pathinfo($baseName, PATHINFO_FILENAME) . '.pdf' : $baseName;

        if (!$filePath || !DocumentStorage::exists($filePath)) {
            return back()->with('error', 'Berkas fisik tidak ditemukan di server.');
        }

        $mimeType = $hasPdf ? 'application/pdf' : ($evidence->file_type ?? DocumentStorage::mimeType($filePath));

        return DocumentStorage::responseInline($filePath, $fileName, $mimeType);
    }

    public function downloadEvidence(FollowUpEvidence $evidence)
    {
        $this->authorizeEvidenceRead($evidence);

        if (!$evidence->file_path || !DocumentStorage::exists($evidence->file_path)) {
            return back()->with('error', 'Berkas fisik tidak ditemukan di server.');
        }

        $fileName = $evidence->file_name ?: basename($evidence->file_path);

        return DocumentStorage::download($evidence->file_path, $fileName);
    }

    /**
     * Auditor SPI verifies (approves) a FollowUp item directly to Closed/Approved.
     * KSPI does not approve individual FollowUp items — KSPI approves the parent Monitoring TL document once all items are verified.
     */
    public function approveEvidence(Request $request, FollowUp $followUp)
    {
        $user = Auth::user();

        if (!in_array($followUp->approval_status, ['pending_auditor', 'pending_kspi']) || !$user->hasRole(['auditor', 'admin'])) {
            abort(403, 'Anda tidak berhak melakukan verifikasi pada tahap ini.');
        }

        DB::transaction(function () use ($request, $followUp, $user) {
            $followUp->update([
                'approval_status' => 'approved',
                'status'          => 'closed',
                'notes'           => null,
            ]);

            Approval::create([
                'approvable_type' => get_class($followUp),
                'approvable_id'   => $followUp->id,
                'approver_id'     => $user->id,
                'approval_level'  => 1,
                'approval_role'   => 'auditor',
                'action'          => 'approve',
                'comments'        => $request->input('comments'),
                'acted_at'        => now(),
            ]);

            $auditeeRecipients = $this->collectDivisionAuditees($followUp);
            foreach ($auditeeRecipients as $u) {
                SpiNotification::create([
                    'user_id'         => $u->id,
                    'title'           => 'Tindak Lanjut Closed',
                    'message'         => 'Bukti tindak lanjut "' . Str::limit($followUp->finding, 40) . '" telah diverifikasi dan disetujui oleh Auditor SPI (' . $user->name . ').',
                    'type'            => 'success',
                    'link'            => route('auditee.show', $followUp),
                    'notifiable_type' => get_class($followUp),
                    'notifiable_id'   => $followUp->id,
                ]);
            }

            // Check if ALL followUps under parent document are now verified (Closed / TDD)
            $parentDoc = $followUp->document;
            if ($parentDoc) {
                $remainingUnverified = $parentDoc->followUps()
                    ->where('approval_status', '!=', 'approved')
                    ->whereNotIn('status', ['closed', 'tdd'])
                    ->count();

                if ($remainingUnverified === 0 && $parentDoc->status === Document::STATUS_PENDING_KSPI) {
                    $kspis = User::role('kspi')->get();
                    foreach ($kspis as $kspi) {
                        SpiNotification::create([
                            'user_id'         => $kspi->id,
                            'title'           => 'Monitoring TL Siap Disetujui KSPI',
                            'message'         => 'Seluruh temuan pada "' . $parentDoc->title . '" telah diverifikasi oleh Auditor SPI. Silakan lakukan persetujuan dokumen sebelum cetak TTD basah.',
                            'type'            => 'approval',
                            'link'            => route('other-activities.tl.show', $parentDoc),
                            'notifiable_type' => Document::class,
                            'notifiable_id'   => $parentDoc->id,
                        ]);
                    }
                }
            }
        });

        return redirect()->back()->with('success', 'Berkas tindak lanjut dikonfirmasi sah oleh Auditor dan berstatus Closed.');
    }

    /**
     * Auditor SPI rejects a FollowUp item back to the auditee division for revision.
     */
    public function rejectEvidence(Request $request, FollowUp $followUp)
    {
        $request->validate([
            'notes' => 'required|string',
        ], [
            'notes.required' => 'Catatan penolakan/revisi wajib diisi.',
        ]);

        $user = Auth::user();

        if (!in_array($followUp->approval_status, ['pending_auditor', 'pending_kspi']) || !$user->hasRole(['auditor', 'admin'])) {
            abort(403, 'Anda tidak berhak menolak pada tahap ini.');
        }

        DB::transaction(function () use ($request, $followUp, $user) {
            $followUp->update([
                'approval_status' => 'rejected',
                'status'          => 'in_progress',
                'notes'           => $request->notes,
            ]);

            Approval::create([
                'approvable_type' => get_class($followUp),
                'approvable_id'   => $followUp->id,
                'approver_id'     => $user->id,
                'approval_level'  => 1,
                'approval_role'   => 'auditor',
                'action'          => 'reject',
                'comments'        => $request->notes,
                'acted_at'        => now(),
            ]);

            $auditeeRecipients = $this->collectDivisionAuditees($followUp);
            foreach ($auditeeRecipients as $u) {
                SpiNotification::create([
                    'user_id'         => $u->id,
                    'title'           => 'Bukti Tindak Lanjut Perlu Revisi',
                    'message'         => 'Bukti tindak lanjut "' . Str::limit($followUp->finding, 35) . '" dikembalikan oleh Auditor SPI: ' . Str::limit($request->notes, 60),
                    'type'            => 'revision',
                    'link'            => route('auditee.show', $followUp),
                    'notifiable_type' => get_class($followUp),
                    'notifiable_id'   => $followUp->id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Bukti dikembalikan ke divisi Auditee untuk diperbaiki.');
    }

    /**
     * Notify Auditor SPI for verification AND notify Asman/Manager in the same division for visibility.
     */
    protected function notifyAfterEvidenceSubmission(FollowUp $followUp, User $uploader): void
    {
        $auditors = User::role('auditor')->get();
        foreach ($auditors as $auditor) {
            SpiNotification::create([
                'user_id'         => $auditor->id,
                'title'           => 'Konfirmasi Berkas Tindak Lanjut',
                'message'         => 'Berkas tindak lanjut "' . Str::limit($followUp->finding, 40) . '" telah diunggah oleh ' . $uploader->name . ' dan menunggu konfirmasi sah dari Auditor SPI.',
                'type'            => 'approval',
                'link'            => route('auditee.show', $followUp),
                'notifiable_type' => get_class($followUp),
                'notifiable_id'   => $followUp->id,
            ]);
        }

        // Informational visibility notification to division Asman & Manager (excluding uploader)
        $dept = $followUp->auditeeDepartment;
        $parentDeptIds = $dept ? $dept->getAllParentIds() : ($followUp->auditee_department_id ? [$followUp->auditee_department_id] : []);
        if (!empty($parentDeptIds)) {
            $supervisors = User::role(['asman', 'manager'])
                ->whereIn('department_id', $parentDeptIds)
                ->where('id', '!=', $uploader->id)
                ->get();

            foreach ($supervisors as $supervisor) {
                SpiNotification::create([
                    'user_id'         => $supervisor->id,
                    'title'           => 'Info Unggah Bukti Divisi',
                    'message'         => $uploader->name . ' telah mengunggah bukti tindak lanjut "' . Str::limit($followUp->finding, 40) . '" langsung ke pihak SPI.',
                    'type'            => 'info',
                    'link'            => route('auditee.show', $followUp),
                    'notifiable_type' => get_class($followUp),
                    'notifiable_id'   => $followUp->id,
                ]);
            }
        }
    }

    /**
     * Collect all users in the auditee's division hierarchy + assigned PIC for notifications.
     */
    protected function collectDivisionAuditees(FollowUp $followUp)
    {
        $dept = $followUp->auditeeDepartment;
        $parentDeptIds = $dept ? $dept->getAllParentIds() : ($followUp->auditee_department_id ? [$followUp->auditee_department_id] : []);
        $picEmail = strtolower(trim($followUp->pic_email ?? ''));

        return User::where(function ($q) use ($followUp, $parentDeptIds, $picEmail) {
            if ($followUp->assigned_to) {
                $q->where('id', $followUp->assigned_to);
            }
            if ($picEmail !== '') {
                $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$picEmail]);
            }
            if (!empty($parentDeptIds)) {
                $q->orWhere(function ($sub) use ($parentDeptIds) {
                    $sub->whereHas('roles', fn($r) => $r->whereIn('name', ['manager', 'asman', 'staff']))
                        ->whereIn('department_id', $parentDeptIds);
                });
            }
        })->get()->unique('id');
    }
}
