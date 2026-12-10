<?php

namespace App\Support;

use InvalidArgumentException;

/** Read-only inventory used before attempting to remove a product from static pages. */
class SouvenirProductReferenceScanner
{
    /**
     * @param  array<string, string>  $files  Repository paths mapped to file contents.
     * @return array{product_page: string, referenced_files: array<string, int>}
     */
    public function scan(string $slug, array $files): array
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new InvalidArgumentException('Slug produk tidak valid.');
        }

        $productPage = 'produk/'.$slug.'.html';
        if (! array_key_exists($productPage, $files)) {
            throw new InvalidArgumentException('Halaman produk tidak ditemukan di sumber yang diperiksa.');
        }

        $references = [];
        foreach ($files as $path => $content) {
            if ($path === $productPage) {
                continue;
            }
            $matches = substr_count($content, $slug);
            if ($matches > 0) {
                $references[$path] = $matches;
            }
        }
        ksort($references);

        return ['product_page' => $productPage, 'referenced_files' => $references];
    }
}
