<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

trait StoresCoverImages
{
    private function coverForPublication(Request $request, ?string $savedCover): ?UploadedFile
    {
        $upload = $request->file('cover_image');
        if ($upload || ! $savedCover) {
            return $upload;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($savedCover)) {
            throw new \DomainException('Foto yang tersimpan tidak ditemukan. Unggah ulang fotonya.');
        }

        return new UploadedFile($disk->path($savedCover), basename($savedCover), null, null, true);
    }

    private function coverAttributes(Request $request, string $directory): array
    {
        if (! $request->hasFile('cover_image')) {
            return [];
        }

        $path = $request->file('cover_image')->store($directory, 'public');
        if ($path === false) {
            throw ValidationException::withMessages(['cover_image' => 'Foto gagal disimpan. Coba unggah lagi.']);
        }

        return ['cover_image' => $path];
    }
}
