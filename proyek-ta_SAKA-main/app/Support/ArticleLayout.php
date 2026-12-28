<?php

namespace App\Support;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ArticleLayout
{
    private const MAX_BLOCKS = 200;

    public static function fromRequest(Request $request, string $intro, ?Article $article): ?array
    {
        if (! $request->boolean('structured_article')) {
            return null;
        }

        $validated = $request->validate([
            'article_blocks' => ['nullable', 'array', 'max:'.self::MAX_BLOCKS],
            'article_blocks.*.type' => ['required', 'in:heading,subheading,paragraph,image,table,faq'],
            'article_blocks.*.text' => ['nullable', 'string', 'max:50000'],
            'article_blocks.*.caption' => ['nullable', 'string', 'max:300'],
            'article_blocks.*.columns' => ['nullable', 'string', 'max:1000'],
            'article_blocks.*.rows' => ['nullable', 'string', 'max:10000'],
            'article_blocks.*.answer' => ['nullable', 'string', 'max:5000'],
            'article_blocks.*.existing' => ['nullable', 'string', 'max:255'],
            'article_blocks.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'article_blocks.max' => 'Isi artikel bisa memuat maksimal :max bagian.',
        ]);

        $savedImages = array_column($article?->editableLayout()['blocks'] ?? [], 'image');
        $blocks = [];
        foreach ($validated['article_blocks'] ?? [] as $index => $block) {
            $type = $block['type'];
            if ($type === 'table') {
                if ($request->boolean('article_with_table')) {
                    $blocks[] = self::table($block, $index);
                }
                continue;
            }
            if ($type === 'image') {
                $image = $block['existing'] ?? null;
                $upload = $block['photo'] ?? null;
                if (! $upload && ! in_array($image, $savedImages, true)) {
                    throw ValidationException::withMessages(["article_blocks.$index.photo" => 'Pilih foto untuk bagian ini.']);
                }
                $blocks[] = ['type' => 'image', 'image' => $upload ? null : $image, 'upload' => $upload, 'caption' => $block['caption'] ?? ''];
                continue;
            }

            $text = trim($block['text'] ?? '');
            $shortText = $type !== 'paragraph';
            if ($text === '' || ($shortText && mb_strlen($text) > 180)) {
                throw ValidationException::withMessages(["article_blocks.$index.text" => $shortText
                    ? 'Isi subjudul maksimal 180 karakter.' : 'Isi paragraf ini atau hapus bagiannya.']);
            }
            if ($type === 'faq') {
                $answer = trim($block['answer'] ?? '');
                if ($answer === '') {
                    throw ValidationException::withMessages(["article_blocks.$index.answer" => 'Isi jawaban untuk pertanyaan ini.']);
                }
                $blocks[] = ['type' => 'faq', 'text' => $text, 'answer' => $answer];
                continue;
            }
            $blocks[] = ['type' => $type, 'text' => $text];
        }

        $layout = ['intro' => $intro, 'blocks' => $blocks];
        if ($request->boolean('article_template')) {
            $layout['template'] = self::template($request, $article);
        }

        return $layout;
    }

    private static function table(array $block, int|string $index): array
    {
        $cells = static fn (string $line) => array_map('trim', explode('|', $line));
        $columns = $cells($block['columns'] ?? '');
        $rows = array_map($cells, self::lines($block['rows'] ?? ''));
        if (count($columns) < 2 || count($columns) > 8 || in_array('', $columns, true) || $rows === [] || count($rows) > 25
            || collect($rows)->contains(fn (array $row) => count($row) !== count($columns))) {
            throw ValidationException::withMessages([
                "article_blocks.$index.rows" => 'Isi 2–8 judul kolom dan 1–25 baris. Pisahkan sel dengan | dan samakan jumlah kolom setiap baris.',
            ]);
        }

        return ['type' => 'table', 'columns' => $columns, 'rows' => $rows, 'caption' => trim($block['caption'] ?? '')];
    }

    private static function template(Request $request, ?Article $article): array
    {
        $data = $request->validate([
            'article_author' => ['nullable', 'string', 'max:120'],
            'article_author_bio' => ['nullable', 'string', 'max:500'],
            'article_author_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'article_cover_caption' => ['nullable', 'string', 'max:300'],
            'article_highlights' => ['nullable', 'string', 'max:2200'],
            'article_conclusion' => ['nullable', 'string', 'max:6000'],
            'article_cta_title' => ['nullable', 'string', 'max:120'],
            'article_cta_description' => ['nullable', 'string', 'max:400'],
            'article_cta_label' => ['required_with:article_cta_url', 'nullable', 'string', 'max:100'],
            'article_cta_url' => ['required_with:article_cta_label,article_cta_title,article_cta_description', 'nullable', 'url:http,https', 'max:500'],
        ]);

        return [
            'author' => trim($data['article_author'] ?? ''),
            'author_bio' => trim($data['article_author_bio'] ?? ''),
            'author_photo' => $article?->editableLayout()['template']['author_photo'] ?? null,
            'author_upload' => $data['article_author_photo'] ?? null,
            'cover_caption' => trim($data['article_cover_caption'] ?? ''),
            'highlights' => self::lines($data['article_highlights'] ?? ''),
            'conclusion' => trim($data['article_conclusion'] ?? ''),
            'cta' => isset($data['article_cta_url']) ? [
                'title' => trim($data['article_cta_title'] ?? ''),
                'description' => trim($data['article_cta_description'] ?? ''),
                'label' => trim($data['article_cta_label']),
                'url' => $data['article_cta_url'],
            ] : null,
        ];
    }

    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), 'strlen'));
    }

    public static function plainText(array $layout): string
    {
        return implode("\n\n", [$layout['intro'], ...array_column($layout['blocks'], 'text')]);
    }

    public static function publicationData(array $data): array
    {
        return $data + (isset($data['body_layout']['links']) ? ['internal_links' => $data['body_layout']['links']] : []);
    }

    public static function storePhotos(array $layout, array &$newPaths): ?array
    {
        if ($layout['blocks'] === [] && ! array_key_exists('auto_links', $layout) && ! isset($layout['template'])) {
            return null;
        }

        foreach ($layout['blocks'] as $index => $block) {
            if (! isset($block['upload'])) {
                unset($layout['blocks'][$index]['upload']);
                continue;
            }
            $path = $block['upload']->store('articles/body', 'public');
            if ($path === false) {
                throw ValidationException::withMessages(['article_blocks' => 'Foto isi gagal disimpan. Coba unggah lagi.']);
            }
            $newPaths[] = $path;
            $layout['blocks'][$index]['image'] = $path;
            unset($layout['blocks'][$index]['upload']);
        }
        if (isset($layout['template']['author_upload'])) {
            $path = $layout['template']['author_upload']->store('articles/authors', 'public');
            if ($path === false) {
                throw ValidationException::withMessages(['article_author_photo' => 'Foto penulis gagal disimpan. Coba unggah lagi.']);
            }
            $newPaths[] = $path;
            $layout['template']['author_photo'] = $path;
        }
        unset($layout['template']['author_upload']);

        return $layout;
    }
}
