<?php

namespace App\Traits;

use App\Models\Document;
use App\Support\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait HandlesDocumentAttachments
{
    /**
     * Menyimpan berkas lampiran (mendukung multi-file dan single-file)
     */
    protected function saveDocumentAttachments(Request $request, Document $document, bool $replaceOld = false): int
    {
        $rawFiles = $request->file('attachments') ?? $request->file('attachment');
        if (!$rawFiles) {
            return 0;
        }

        $files = is_array($rawFiles) ? $rawFiles : [$rawFiles];
        if (empty($files)) {
            return 0;
        }

        if ($replaceOld) {
            foreach ($document->attachments as $oldAtt) {
                DocumentStorage::delete($oldAtt->file_path);
                DocumentStorage::delete($oldAtt->pdf_path);
                $oldAtt->delete();
            }
        }

        $savedCount = 0;
        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            $originalName = DocumentStorage::sanitizeFileName($file->getClientOriginalName(), 'lampiran');
            $subDir = 'attachments/' . date('Y/m');
            $path = DocumentStorage::storeUploaded($file, $subDir);

            $document->attachments()->create([
                'uploaded_by' => Auth::id(),
                'file_name'   => $originalName,
                'file_path'   => $path,
                'file_type'   => $file->getClientMimeType(),
                'file_size'   => $file->getSize(),
                'description' => 'Lampiran Dokumen',
                'pdf_path'    => null,
            ]);

            $savedCount++;
        }

        return $savedCount;
    }
}
