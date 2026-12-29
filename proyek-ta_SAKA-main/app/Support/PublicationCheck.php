<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Product;
use App\Models\Website;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class PublicationCheck
{
    public static function track(Article|Product $item, ?string $sha, bool $removed = false): void
    {
        if (! $sha || $sha === 'already_requested' || ! $item->source_url) {
            return;
        }
        $domain = preg_replace('/^www\./', '', strtolower((string) parse_url($item->source_url, PHP_URL_HOST)));
        $site = Website::where('domain', $domain)->first();
        if (! $site || ! SitePublication::supports($site)) {
            return;
        }
        $path = preg_replace('~(?:\.html)?/?$~', '', parse_url($item->source_url, PHP_URL_PATH) ?? '');
        DB::table('publication_checks')->where('website_id', $site->id)->where('path', $path)
            ->where('status', 'pending')->update(['status' => 'superseded']);
        DB::table('publication_checks')->insert([
            'website_id' => $site->id, 'domain' => $domain, 'path' => $path, 'removed' => $removed,
            'caption' => $item instanceof Article ? $item->title : $item->name,
            'commit_sha' => $sha, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A different revision or a failed request must never be reported as verified. */
    public static function mismatch(object $check): ?string
    {
        $domain = $check->domain;
        $profile = config('saka-static-sites', [])[$domain] ?? null;
        if ((! $profile && $domain !== SouvenirSiteContent::DOMAIN)
            || ! preg_match('~^/(blog|produk|paket)/[a-z0-9]+(?:-[a-z0-9]+)*$~D', $check->path, $parts)) {
            return 'Tujuan tidak dikenali';
        }
        $prefix = in_array($domain, ['parcellebaran.web.id', 'souvenirlebaran.web.id', 'souvenirwisuda.web.id', 'totebag.my.id'], true) ? 'www.' : '';
        $base = 'https://'.$prefix.$domain;
        $catalog = $parts[1] === 'blog' ? 'blog' : ($profile['products'] ?? 'paket');
        $fetch = fn ($path) => Http::withoutRedirecting()->connectTimeout(3)->timeout(6)
            ->withHeaders(['Cache-Control' => 'no-cache'])->get($base.$path);
        try {
            $release = $fetch('/saka-release.json');
            if (! $release->ok() || $release->json('commit') !== $check->commit_sha) {
                return 'SHA deployment belum cocok';
            }
            $page = $fetch($check->path);
            $list = $fetch('/'.$catalog);
            $data = $domain === 'totebag.my.id' && $catalog === 'produk' ? $fetch('/assets/js/catalog-data.js') : null;
        } catch (ConnectionException) {
            return 'Koneksi terputus';
        }
        if (! $list->ok() || ($data && ! $data->ok()) || ! str_contains(strtolower($list->body()), '<main')) {
            return 'Daftar tidak dapat dibaca';
        }
        $listed = false;
        foreach (PublicArticlePage::xpath($list->body())->query('//main//a/@href') as $link) {
            $path = (string) parse_url($link->nodeValue, PHP_URL_PATH);
            if ('/'.ltrim(preg_replace('~(?:\.html)?/?$~', '', $path), '/') === $check->path) {
                $listed = true;
                break;
            }
        }
        if ($data) {
            $present = preg_match('/"id"\s*:\s*"'.preg_quote(basename($check->path), '/').'"/', $data->body());
            $listed = $check->removed ? ($listed || $present) : (bool) $present;
        }
        if ($check->removed) {
            return ! $listed && in_array($page->status(), [404, 410], true) ? null : 'Penghapusan belum terkonfirmasi';
        }
        if (! $listed || ! $page->ok()) {
            return 'Daftar atau detail belum sesuai';
        }
        $title = PublicArticlePage::xpath($page->body())->evaluate('string(//main//h1)');
        $normalize = fn ($value) => trim(preg_replace('/\s+/u', ' ', $value));

        return $normalize($title) === $normalize($check->caption) ? null : 'Judul halaman belum sesuai';
    }
}
