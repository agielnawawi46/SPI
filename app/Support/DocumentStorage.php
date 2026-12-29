<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentStorage
{
    public const PRIVATE_DISK = 'local';
    public const LEGACY_PUBLIC_DISK = 'public';

    /**
     * Sanitize a filename to prevent directory traversal, quote injection, or header splitting.
     */
    public static function sanitizeFileName(?string $name, string $fallback = 'file'): string
    {
        $normalized = str_replace('\\', '/', (string) $name);
        $base = basename($normalized);
        $clean = preg_replace('/[\x00-\x1F\x7F"\\\\;\/]+/', '', $base) ?? '';
        $clean = str_replace('..', '', $clean);
        $clean = ltrim($clean, '. ');

        return $clean !== '' ? $clean : $fallback;
    }

    /**
     * Store an uploaded file inside private disk storage using a sanitized unique filename.
     */
    public static function storeUploaded(UploadedFile $file, string $directory): string
    {
        $cleanName = self::sanitizeFileName($file->getClientOriginalName(), 'dokumen');
        $storedName = time() . '_' . uniqid('', true) . '_' . $cleanName;

        return $file->storeAs(trim($directory, '/'), $storedName, self::PRIVATE_DISK);
    }

    /**
     * Resolve which storage disk contains the path (private 'local' preferred, legacy 'public' fallback).
     */
    public static function resolveDisk(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (Storage::disk(self::PRIVATE_DISK)->exists($path)) {
            return self::PRIVATE_DISK;
        }

        if (Storage::disk(self::LEGACY_PUBLIC_DISK)->exists($path)) {
            return self::LEGACY_PUBLIC_DISK;
        }

        return null;
    }

    public static function exists(?string $path): bool
    {
        return self::resolveDisk($path) !== null;
    }

    public static function size(?string $path): int
    {
        $disk = self::resolveDisk($path);

        return $disk ? (int) Storage::disk($disk)->size($path) : 0;
    }

    public static function mimeType(?string $path): ?string
    {
        $disk = self::resolveDisk($path);

        return $disk ? Storage::disk($disk)->mimeType($path) : null;
    }

    public static function realPath(?string $path): ?string
    {
        $disk = self::resolveDisk($path);
        if (!$disk) {
            return null;
        }

        $real = Storage::disk($disk)->path($path);

        return is_file($real) ? $real : null;
    }

    public static function delete(?string $path): void
    {
        if (empty($path)) {
            return;
        }

        foreach ([self::PRIVATE_DISK, self::LEGACY_PUBLIC_DISK] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    public static function responseInline(string $path, string $fileName, ?string $mimeType = null): StreamedResponse
    {
        $disk = self::resolveDisk($path);
        abort_if(!$disk, 404, 'Berkas fisik tidak ditemukan di server.');

        $safeName = self::sanitizeFileName($fileName);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $isInline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
        $resolvedMime = $mimeType ?: (Storage::disk($disk)->mimeType($path) ?? 'application/octet-stream');

        return Storage::disk($disk)->response($path, $safeName, [
            'Content-Type'           => $resolvedMime,
            'Content-Disposition'    => ($isInline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function download(string $path, string $fileName): StreamedResponse
    {
        $disk = self::resolveDisk($path);
        abort_if(!$disk, 404, 'Berkas fisik tidak ditemukan di server.');

        $safeName = self::sanitizeFileName($fileName);

        return Storage::disk($disk)->download($path, $safeName, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
