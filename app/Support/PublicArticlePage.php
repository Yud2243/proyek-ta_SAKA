<?php

namespace App\Support;

use DOMDocument;
use DOMNode;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Psr\Http\Message\UriInterface;

class PublicArticlePage
{
    public static function sameSite(UriInterface $url, string $domain): bool
    {
        return $url->getScheme() === 'https'
            && in_array($url->getHost(), [$domain, 'www.'.$domain], true)
            && $url->getPort() === null && $url->getUserInfo() === '';
    }

    public static function slug(string $value, string $base, string $domain): ?string
    {
        $url = self::resolve($value, $base, $domain);
        if (! $url || ! preg_match('~^/blog/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html|/index\.html)?/?$~D', $url->getPath(), $match)
            || in_array($match[1], ['index', 'blog'], true)) {
            return null;
        }

        return $match[1];
    }

    public static function parse(string $html, string $url, string $domain, string $slug): ?array
    {
        $xpath = self::xpath($html);
        $first = fn (string $query) => self::text($xpath->query($query)->item(0));
        $canonical = $first('//link[@rel="canonical"]/@href');
        if ($canonical !== '' && self::slug($canonical, $url, $domain) !== $slug) {
            return null;
        }
        $title = $first('//main//h1 | //article//h1');
        $body = $xpath->query('//main//*[contains(@class,"article-body") or contains(@class,"article-content") or contains(@class,"content-body") or contains(@class,"saka-body")]')->item(0)
            ?? $xpath->query('//main//article[.//h1] | //main//article')->item(0);
        if (! $body && $domain === 'souvenirlebaran.web.id') {
            $body = self::lebaranDocumentBody($xpath);
        }
        if ($title === '' || ! $body || $xpath->query('//meta[translate(@http-equiv,"REFSH","refsh")="refresh"]')->length) {
            return null;
        }

        $description = $first('//meta[@name="description"]/@content');
        $cover = self::imageUrl($first('//meta[@property="og:image"]/@content'), $url, $domain)
            ?? self::imageUrl($first('//main//img/@src'), $url, $domain);
        $blocks = [];
        foreach ($xpath->query('.//h2 | .//h3 | .//h4 | .//p[not(ancestor::li or ancestor::tr)] | .//li[not(descendant::li)] | .//tr | .//summary | .//figure//img', $body) as $node) {
            if ($xpath->evaluate('boolean(ancestor::nav or ancestor::aside or ancestor::footer)', $node)) {
                continue;
            }
            if ($node->nodeName === 'img') {
                $image = self::imageUrl($node->getAttribute('src'), $url, $domain);
                if ($image && $image !== $cover) {
                    $blocks[] = ['type' => 'image', 'url' => $image, 'caption' => mb_substr($node->getAttribute('alt'), 0, 300)];
                }
                continue;
            }
            $text = self::text($node);
            if ($text !== '') {
                $blocks[] = [
                    'type' => in_array($node->nodeName, ['h2', 'h3', 'h4'], true) ? 'heading' : 'paragraph',
                    'text' => $node->nodeName === 'li' ? '• '.$text : $text,
                ];
            }
        }
        if ($blocks === [] && self::text($body) !== '') {
            $blocks[] = ['type' => 'paragraph', 'text' => trim($body->textContent)];
        }
        if (array_column($blocks, 'text') === []) {
            return null;
        }
        $published = $first('//meta[@property="article:published_time"]/@content');
        if ($published === '' && preg_match('/"datePublished"\s*:\s*"(\d{4}-\d\d-\d\d[^"]*)"/', $html, $date)) {
            $published = $date[1];
        }
        try {
            $published = $published !== '' ? Carbon::parse($published, 'Asia/Jakarta')->utc() : null;
        } catch (InvalidArgumentException) {
            $published = null;
        }

        return [
            'title' => mb_substr($title, 0, 180),
            'excerpt' => mb_substr($description, 0, 600),
            'meta_title' => mb_substr($first('//title'), 0, 180),
            'meta_description' => mb_substr($description, 0, 300),
            'published_at' => $published,
            'cover' => $cover,
            'blocks' => $blocks,
        ];
    }

    /** Older Lebaran pages wrap the article and its navigation in a single div. */
    public static function lebaranDocumentBody(DOMXPath $xpath): ?DOMNode
    {
        $document = $xpath->query('//main//div[contains(concat(" ",normalize-space(@class)," ")," lb-article-doc ")][.//h1]')->item(0);
        if (! $document) {
            return null;
        }

        $body = $document->cloneNode(true);
        foreach ($xpath->query('.//header | .//nav | .//footer | .//*[contains(concat(" ",normalize-space(@class)," ")," lb-toc ") or contains(concat(" ",normalize-space(@class)," ")," lb-cta-box ")]', $body) as $node) {
            $node->parentNode?->removeChild($node);
        }

        return $body;
    }

    public static function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private static function imageUrl(string $value, string $base, string $domain): ?string
    {
        $url = self::resolve($value, $base, $domain);

        return $url && preg_match('~\.(?:jpg|jpeg|png|webp)$~iD', $url->getPath()) ? (string) $url->withFragment('') : null;
    }

    private static function resolve(string $value, string $base, string $domain): ?UriInterface
    {
        if (trim($value) === '') {
            return null;
        }
        try {
            $url = UriResolver::resolve(new Uri($base), new Uri(trim($value)));

            return self::sameSite($url, $domain) ? $url : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function text(?DOMNode $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', $node?->textContent ?? '') ?? '');
    }
}
