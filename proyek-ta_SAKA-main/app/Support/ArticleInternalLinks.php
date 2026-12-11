<?php

namespace App\Support;

use App\Models\User;
use App\Models\Website;
use Illuminate\Support\HtmlString;

class ArticleInternalLinks
{
    private const COMMON_WORDS = [
        'ada', 'agar', 'atau', 'bagi', 'bag', 'bisa', 'buat', 'cara', 'custom', 'dalam',
        'dan', 'dari', 'dengan', 'goodie', 'hampers', 'ini', 'itu', 'juga', 'lebaran',
        'lebih', 'oleh', 'pada', 'paket', 'parcel', 'produk', 'saat', 'saja', 'souvenir',
        'tentang', 'terbaik', 'untuk', 'yang',
    ];

    public static function paragraphs(array $layout): array
    {
        return [$layout['intro'], ...array_column(array_filter($layout['blocks'], fn ($block) => $block['type'] === 'paragraph'), 'text')];
    }

    public function suggest(Website $site, User $user, string $title, array $paragraphs, ?int $articleId = null): array
    {
        $body = implode("\n\n", $paragraphs);
        $context = self::words($title.' '.$body);
        $candidates = [];
        foreach (['articles' => ['title', 'read_article'], 'products' => ['name', 'read_catalog']] as $table => [$label, $permission]) {
            if (! $user->hasWebsitePermission($site, $permission)) {
                continue;
            }
            $items = $site->{$table}()->published()->whereNotNull("$table.source_url")
                ->when($table === 'articles' && $articleId !== null, fn ($query) => $query->where('articles.id', '<>', $articleId))
                ->get(["$table.$label", "$table.source_url"]);

            foreach ($items as $item) {
                $url = $this->internalUrl($item->source_url, $site->domain, $table === 'articles');
                if ($url === null || isset($candidates[$url])) {
                    continue;
                }
                $name = trim($item->{$label});
                $slug = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
                $phrase = str_replace('-', ' ', $slug);
                $anchors = array_values(array_unique([$name, $phrase]));
                usort($anchors, fn ($left, $right) => mb_strlen($right) <=> mb_strlen($left));
                $matched = null;
                foreach ($anchors as $anchor) {
                    if (str_contains($anchor, ' ') && preg_match(self::pattern($anchor), $body, $match)) {
                        $matched = $match[0];
                        break;
                    }
                }
                $overlap = count(array_intersect($context, self::words($name.' '.$phrase)));
                if ($matched === null && $overlap < 2) {
                    continue;
                }
                $candidates[$url] = ['url' => $url, 'title' => $name, 'anchor' => $matched, 'score' => $overlap];
            }
        }

        usort($candidates, fn ($left, $right) => [$right['anchor'] !== null, $right['score'], mb_strlen($right['anchor'] ?? '')]
            <=> [$left['anchor'] !== null, $left['score'], mb_strlen($left['anchor'] ?? '')]);

        return array_map(static function (array $candidate): array {
            unset($candidate['score']);
            return $candidate;
        }, array_slice($candidates, 0, 5));
    }

    public static function preview(array $paragraphs, array $links): array
    {
        $used = [];
        $parts = [];
        foreach ($paragraphs as $text) {
            $parts[] = self::parts($text, $links, $used);
        }

        return [
            'parts' => $parts,
            'related' => array_values(array_filter($links, fn ($link) => ! isset($used[$link['url']]))),
            'count' => count($links),
        ];
    }

    public static function renderParts(array $parts): HtmlString
    {
        return new HtmlString(implode('', array_map(fn ($part) => isset($part['url'])
            ? '<a href="'.e($part['url']).'" target="_blank" rel="noopener noreferrer">'.e($part['text']).'</a>'
            : e($part['text']), $parts)));
    }

    private static function parts(string $text, array $links, array &$used): array
    {
        $matches = [];
        foreach ($links as $link) {
            if ($link['anchor'] && ! isset($used[$link['url']]) && preg_match(self::pattern($link['anchor']), $text, $match, PREG_OFFSET_CAPTURE)) {
                [$value, $offset] = $match[0];
                $matches[] = ['text' => $value, 'offset' => $offset, 'url' => $link['url']];
            }
        }
        usort($matches, fn ($left, $right) => [$left['offset'], -strlen($left['text'])] <=> [$right['offset'], -strlen($right['text'])]);

        $parts = [];
        $cursor = 0;
        foreach ($matches as $match) {
            if ($match['offset'] < $cursor) {
                continue;
            }
            $parts[] = ['text' => substr($text, $cursor, $match['offset'] - $cursor)];
            $parts[] = ['text' => $match['text'], 'url' => $match['url']];
            $used[$match['url']] = true;
            $cursor = $match['offset'] + strlen($match['text']);
        }
        $parts[] = ['text' => substr($text, $cursor)];

        return $parts;
    }

    private function internalUrl(string $source, string $domain, bool $article): ?string
    {
        $url = parse_url($source);
        if (! is_array($url) || ($url['scheme'] ?? null) !== 'https'
            || ! in_array(strtolower($url['host'] ?? ''), [strtolower($domain), 'www.'.strtolower($domain)], true)
            || array_intersect(['user', 'pass', 'port', 'query', 'fragment'], array_keys($url))) {
            return null;
        }
        $folder = $article ? 'blog' : '(?:produk|paket)';
        if (! preg_match('~^/'.$folder.'/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D', $url['path'] ?? '', $parts)
            || in_array($parts[1], ['index', 'blog', 'paket', 'produk'], true)) {
            return null;
        }

        return $source;
    }

    private static function pattern(string $phrase): string
    {
        return '~(?<![\p{L}\p{N}])'.preg_quote($phrase, '~').'(?![\p{L}\p{N}])~iu';
    }

    private static function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_unique(array_filter(array_diff($words, self::COMMON_WORDS), fn ($word) => mb_strlen($word) >= 3 && ! ctype_digit($word)));
    }
}
