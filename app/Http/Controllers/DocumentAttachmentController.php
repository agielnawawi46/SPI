<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Support\Facades\Auth;

class DocumentAttachmentController extends Controller
{
    /**
     * Authorize view/download access for a document and its attachments.
     */
    protected function authorizeDocumentRead(Document $document): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        if ($user->hasRole(['admin', 'kspi', 'auditor', 'direktur', 'komisaris'])) {
            return;
        }

        $document->loadMissing('documentType');
        $slug = $document->documentType?->slug;

        if ($slug === 'bak' && $user->hasRole(['manager', 'asman', 'staff']) && $document->belongsToUserDivision($user)) {
            return;
        }

        if ($slug === 'monitoring-tl' && $user->hasRole(['manager', 'asman', 'staff'])
            && $document->followUps()->visibleToAuditee($user)->exists()) {
            return;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk melihat atau mengunduh berkas ini.');
    }

    /**
     * Authorize attachment deletion according to role and document workflow status.
     */
    protected function authorizeAttachmentDestroy(Document $document): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        if ($user->hasRole('admin')) {
            return;
        }

        if ($user->hasRole('komisaris')) {
            abort(403, 'Akun Komisaris hanya memiliki hak baca.');
        }

        $document->loadMissing('documentType');
        $typeSlug = $document->documentType?->slug;
        $isLockedDigital = in_array($typeSlug, Document::DIGITAL_WORKFLOW_SLUGS, true)
            && in_array($document->status, [
                Document::STATUS_READY_FOR_SIGNATURE,
                Document::STATUS_PENDING_SIGNED_VERIFICATION,
                Document::STATUS_APPROVED,
            ], true);

        if ($isLockedDigital) {
            abort(403, 'Dokumen yang sudah masuk tahap TTD basah atau Closed tidak dapat diubah lampirannya.');
        }

        if ($user->hasRole(['auditor', 'kspi'])) {
            return;
        }

        if ($user->hasRole(['manager', 'asman', 'staff']) && $document->canBeEditedBy($user)) {
            return;
        }

        if ($user->hasRole('direktur') && $document->canBeEditedBy($user)) {
            return;
        }

        abort(403, 'Anda tidak memiliki hak akses untuk menghapus berkas lampiran ini.');
    }

    /**
     * Preview / Stream attachment file in browser.
     */
    public function view(DocumentAttachment $attachment)
    {
        if ($attachment->document) {
            $this->authorizeDocumentRead($attachment->document);
        } elseif (!Auth::user()?->hasRole(['admin', 'kspi', 'auditor', 'direktur', 'komisaris'])) {
            abort(403);
        }
        // Prefer converted PDF if available so browser can render it inline
        $hasPdf = $attachment->pdf_path && DocumentStorage::exists($attachment->pdf_path);
        $filePath = $hasPdf ? $attachment->pdf_path : $attachment->file_path;
        $fileName = $hasPdf ? pathinfo($attachment->file_name, PATHINFO_FILENAME) . '.pdf' : $attachment->file_name;

        if (!$filePath || !DocumentStorage::exists($filePath)) {
            return back()->with('error', 'Berkas fisik tidak ditemukan di server.');
        }

        $mimeType = $hasPdf ? 'application/pdf' : ($attachment->file_type ?? DocumentStorage::mimeType($filePath));

        return DocumentStorage::responseInline($filePath, $fileName, $mimeType);
    }

    /**
     * Download attachment file with original clean filename.
     */
    public function download(DocumentAttachment $attachment)
    {
        if ($attachment->document) {
            $this->authorizeDocumentRead($attachment->document);
        } elseif (!Auth::user()?->hasRole(['admin', 'kspi', 'auditor', 'direktur', 'komisaris'])) {
            abort(403);
        }
        if (!$attachment->file_path || !DocumentStorage::exists($attachment->file_path)) {
            return back()->with('error', 'Berkas fisik tidak ditemukan di server.');
        }

        return DocumentStorage::download(
            $attachment->file_path,
            $attachment->file_name
        );
    }

    /**
     * Download all attachments of a document (single file or ZIP if multiple).
     */
    public function downloadDocument(Document $document)
    {
        $this->authorizeDocumentRead($document);
        $attachments = $document->attachments()->get();

        if ($attachments->isEmpty()) {
            return redirect()->back()->with('error', 'Belum ada berkas untuk diunduh.');
        }

        if ($attachments->count() === 1) {
            $single = $attachments->first();
            if ($single->file_path && DocumentStorage::exists($single->file_path)) {
                return DocumentStorage::download($single->file_path, $single->file_name);
            }
            return redirect()->back()->with('error', 'File tidak ditemukan di server.');
        }

        $cleanTitle = \Illuminate\Support\Str::slug($document->title) ?: 'Dokumen';
        $zipFileName = $cleanTitle . '_Semua_Dokumen.zip';
        $tempDir = storage_path('app/temp');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $zipPath = $tempDir . '/' . uniqid('zip_') . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
            $usedNames = [];
            $addedCount = 0;

            foreach ($attachments as $att) {
                $realPath = DocumentStorage::realPath($att->file_path);
                if ($realPath) {
                    $name = DocumentStorage::sanitizeFileName($att->file_name);
                    if (in_array($name, $usedNames)) {
                        $ext = pathinfo($name, PATHINFO_EXTENSION);
                        $base = pathinfo($name, PATHINFO_FILENAME);
                        $name = $base . '_' . ($addedCount + 1) . ($ext ? '.' . $ext : '');
                    }
                    $usedNames[] = $name;
                    $zip->addFile($realPath, $name);
                    $addedCount++;
                }
            }
            $zip->close();

            if ($addedCount > 0 && file_exists($zipPath)) {
                return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);
            }
        }

        return redirect()->back()->with('error', 'Gagal membuat arsip berkas zip.');
    }

    public function destroy(Document $document, DocumentAttachment $attachment)
    {
        if ($attachment->document_id !== $document->id) {
            abort(404);
        }

        $this->authorizeAttachmentDestroy($document);

        if ($attachment->category === DocumentAttachment::CATEGORY_SIGNED_DOCUMENT
            && in_array($document->status, [Document::STATUS_PENDING_SIGNED_VERIFICATION, Document::STATUS_APPROVED])) {
            return back()->withErrors('Berkas bertanda tangan basah yang sedang diverifikasi atau sudah Closed tidak dapat dihapus.');
        }

        DocumentStorage::delete($attachment->file_path);
        DocumentStorage::delete($attachment->pdf_path);
        $attachment->delete();

        // Jika semua berkas lampiran pendukung sudah terhapus pada dokumen non-digital, kembalikan ke Draft
        if (!$document->isDigitalFormWorkflow() && $document->supportingAttachments()->count() === 0 && $document->status !== Document::STATUS_DRAFT) {
            $document->update(['status' => Document::STATUS_DRAFT]);

            // Jika dokumen terkait dengan PKPT utama, sinkronkan juga model PKPT
            if ($document->pkpt_id && $document->pkpt) {
                $document->pkpt->update([
                    'status'    => 'draft',
                    'file_name' => null,
                    'file_path' => null,
                    'file_size' => 0,
                    'file_type' => null,
                ]);
            }
        }

        return back()->with('success', 'Berkas lampiran berhasil dihapus.');
    }
}
