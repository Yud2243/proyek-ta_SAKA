<?php

namespace Tests\Unit;

use App\Support\SouvenirProductReferenceScanner;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SouvenirProductReferenceScannerTest extends TestCase
{
    public function test_it_lists_other_files_referencing_the_product(): void
    {
        $result = (new SouvenirProductReferenceScanner)->scan('plakat-akrilik', [
            'produk/plakat-akrilik.html' => '<h1>Plakat</h1>',
            'paket.html' => '<a href="/produk/plakat-akrilik">Plakat</a>',
            'sitemap.xml' => '<loc>https://example.test/produk/plakat-akrilik</loc>',
            'produk/lain.html' => '<a href="#plakat-akrilik">Lihat</a>',
            'tidak-terkait.html' => 'Konten lain',
        ]);

        $this->assertSame('produk/plakat-akrilik.html', $result['product_page']);
        $this->assertSame(['paket.html' => 1, 'produk/lain.html' => 1, 'sitemap.xml' => 1], $result['referenced_files']);
    }

    public function test_it_rejects_invalid_slugs_and_missing_product_pages(): void
    {
        $scanner = new SouvenirProductReferenceScanner;
        try {
            $scanner->scan('../secret', []);
            $this->fail('Slug tidak aman seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Slug produk tidak valid.', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $scanner->scan('hilang', []);
    }
}
