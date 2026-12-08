<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

final class SouvenirSiteContent
{
    public const DOMAIN = 'souvenirpernikahan.web.id';

    public function read(string $root, string $folder): array
    {
        $assets = realpath($root.'/assets/images');
        $files = glob($root.'/'.$folder.'/*.html');
        if (! $assets || ! $files) {
            throw new RuntimeException("Halaman atau foto sumber tidak ditemukan untuk {$folder}.");
        }

        $items = [];
        foreach ($files as $file) {
            $slug = pathinfo($file, PATHINFO_FILENAME);
            if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
                throw new RuntimeException("Nama halaman tidak valid: {$slug}.");
            }

            $html = file_get_contents($file);
            if ($html === false) {
                throw new RuntimeException("Gagal membaca {$folder}/{$slug}.html.");
            }

            $doc = new DOMDocument;
            $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($doc);
            foreach ($xpath->query('//script | //style | //svg | //template') as $node) {
                $node->parentNode->removeChild($node);
            }

            $title = $this->first($xpath, '//main//h1');
            $image = $this->first($xpath, '//meta[@property="og:image"]/@content');
            $imagePath = parse_url($image, PHP_URL_PATH);
            $cover = $imagePath ? realpath($root.'/'.ltrim(rawurldecode($imagePath), '/')) : false;

            if ($title === '' || ! $cover || ! is_file($cover) || ! str_starts_with($cover, $assets.DIRECTORY_SEPARATOR)
                || ! preg_match('/\.(?:webp|png|jpe?g)$/iD', $cover)) {
                throw new RuntimeException("Judul atau foto sumber tidak valid: {$folder}/{$slug}.");
            }

            $items[] = [
                'cover' => $cover,
                'data' => [
                    'slug' => $slug,
                    'source_url' => 'https://'.self::DOMAIN.'/'.$folder.'/'.$slug,
                    'status' => 'published',
                ] + ($folder === 'produk' ? $this->product($xpath, $title) : $this->article($xpath, $title)),
            ];
        }

        return $items;
    }

    private function product(DOMXPath $xpath, string $title): array
    {
        $price = $this->first($xpath, '//*['.$this->hasClass('spec-price').']');
        preg_match_all('/\bRp\s*([0-9]+(?:\.[0-9]{3})*)/iu', $price, $matches);
        $prices = array_map(fn ($price) => (int) str_replace('.', '', $price), $matches[1]);
        if (count($prices) < 1 || count($prices) > 2 || (isset($prices[1]) && $prices[1] < $prices[0])) {
            throw new RuntimeException("Harga produk tidak dapat dibaca: {$title}.");
        }

        return [
            'name' => $title,
            'category' => $this->first($xpath, '//nav['.$this->hasClass('pdp-breadcrumb-nav').']//a[starts-with(@href, "/paket/")]') ?: null,
            'price' => $prices[0],
            'price_max' => $prices[1] ?? null,
            'description' => $this->blocks($xpath, 'detail-simple-desc')
                ?: $this->first($xpath, '//meta[@name="description"]/@content'),
        ];
    }

    private function article(DOMXPath $xpath, string $title): array
    {
        $description = $this->first($xpath, '//meta[@name="description"]/@content');
        $date = $this->first($xpath, '//meta[@property="article:published_time"]/@content');
        $content = $this->blocks($xpath, 'gs-article__body');
        if ($content === '' || $date === '') {
            throw new RuntimeException("Isi atau tanggal terbit artikel belum lengkap: {$title}.");
        }

        return [
            'title' => $title,
            'category' => mb_substr($this->first($xpath, '//*['.$this->hasClass('gs-article__category').']'), 0, 100) ?: null,
            'excerpt' => mb_substr($description, 0, 600) ?: null,
            'content' => $content,
            'meta_title' => mb_substr($this->first($xpath, '//title'), 0, 180) ?: null,
            'meta_description' => mb_substr($description, 0, 300) ?: null,
            'published_at' => CarbonImmutable::parse($date)->setTimezone(config('app.timezone')),
        ];
    }

    private function blocks(DOMXPath $xpath, string $class): string
    {
        $body = $xpath->query('//*['.$this->hasClass($class).']')->item(0);
        if (! $body) {
            return '';
        }

        $blocks = $xpath->query('.//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//p[not(ancestor::li or ancestor::tr)] | .//li[not(descendant::li)] | .//tr | .//figcaption | .//summary', $body);
        $lines = [];
        foreach ($blocks as $block) {
            $text = $this->normalize($block->textContent);
            if ($block instanceof DOMElement && $block->tagName === 'tr') {
                $cells = [];
                foreach ($xpath->query('./th | ./td', $block) as $cell) {
                    $cells[] = $this->normalize($cell->textContent);
                }
                $text = implode(' · ', $cells);
            }
            if ($text !== '') {
                $lines[] = $block->nodeName === 'li' ? '• '.$text : $text;
            }
        }

        return implode("\n\n", $lines);
    }

    private function first(DOMXPath $xpath, string $expression): string
    {
        return $this->normalize($xpath->evaluate("string(({$expression})[1])"));
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? $value);
    }

    private function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }
}
