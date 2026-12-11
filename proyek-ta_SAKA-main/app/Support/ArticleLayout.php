<?php

namespace App\Support;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ArticleLayout
{
    public static function fromRequest(Request $request, string $intro, ?Article $article): ?array
    {
        if (! $request->boolean('structured_article')) {
            return null;
        }

        $validated = $request->validate([
            'article_blocks' => ['nullable', 'array'],
            'article_blocks.*.type' => ['required', 'in:heading,paragraph,image'],
            'article_blocks.*.text' => ['nullable', 'string', 'max:50000'],
            'article_blocks.*.caption' => ['nullable', 'string', 'max:300'],
            'article_blocks.*.existing' => ['nullable', 'string', 'max:255'],
            'article_blocks.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $savedImages = array_column($article?->editableLayout()['blocks'] ?? [], 'image');
        $blocks = [];
        foreach ($validated['article_blocks'] ?? [] as $index => $block) {
            $type = $block['type'];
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
            if ($text === '' || ($type === 'heading' && mb_strlen($text) > 180)) {
                throw ValidationException::withMessages(["article_blocks.$index.text" => $type === 'heading'
                    ? 'Isi subjudul maksimal 180 karakter.' : 'Isi paragraf ini atau hapus bagiannya.']);
            }
            $blocks[] = ['type' => $type, 'text' => $text];
        }

        return ['intro' => $intro, 'blocks' => $blocks];
    }

    public static function plainText(array $layout): string
    {
        return implode("\n\n", [$layout['intro'], ...array_column($layout['blocks'], 'text')]);
    }

    public static function storePhotos(array $layout, array &$newPaths): ?array
    {
        if ($layout['blocks'] === [] && ! array_key_exists('auto_links', $layout)) {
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

        return $layout;
    }
}
