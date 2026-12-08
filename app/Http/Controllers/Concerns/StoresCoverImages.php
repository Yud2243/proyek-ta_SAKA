<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

trait StoresCoverImages
{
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
