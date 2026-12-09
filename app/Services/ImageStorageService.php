<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageStorageService
{
    /**
     * Persist a base64 data URI (from HTML5 signature or sketch canvas) safely onto public disk.
     */
    public function storeBase64Image(?string $dataUri, string $directory): ?string
    {
        if (! $dataUri || ! str_starts_with($dataUri, 'data:image/')) {
            return null;
        }

        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/s', $dataUri, $matches)) {
            return null;
        }

        $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
        $binary = base64_decode($matches[2], true);

        if ($binary === false || strlen($binary) > 5 * 1024 * 1024) {
            return null;
        }

        $filename = trim($directory, '/').'/'.Str::uuid()->toString().'.'.$ext;
        Storage::disk('public')->put($filename, $binary);

        return $filename;
    }

    /**
     * Store uploaded photo file on public disk.
     */
    public function storeUploadedPhoto(UploadedFile $file, string $directory = 'photos'): string
    {
        return $file->store($directory, 'public');
    }

    public function deleteIfExists(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'data:image/') && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
