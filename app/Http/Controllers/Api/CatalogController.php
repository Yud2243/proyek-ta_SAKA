<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;

class CatalogController extends Controller
{
    public function products(Website $website)
    {
        $products = $website->products()
            ->with('images')
            ->published()
            ->latest()
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'category' => $product->category,
                'price' => $product->public_price !== null ? (float) $product->public_price : null,
                'price_max' => $product->public_price_max !== null ? (float) $product->public_price_max : null,
                'description' => $product->description,
                'cover_image_url' => $this->imageUrl($product->cover_image),
                'images' => $product->images->map(fn ($image) => [
                    'url' => $this->imageUrl($image->path),
                    'alt_text' => $image->alt_text,
                ]),
                'updated_at' => $product->updated_at->toIso8601String(),
            ]);

        return response()->json(['website' => $website->only('name', 'slug', 'domain'), 'data' => $products]);
    }

    public function articles(Website $website)
    {
        $articles = $website->articles()
            ->published()
            ->latest('published_at')
            ->get()
            ->map(fn ($article) => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'category' => $article->category,
                'excerpt' => $article->excerpt,
                'content' => $article->content,
                'cover_image_url' => $this->imageUrl($article->cover_image),
                'meta_title' => $article->meta_title,
                'meta_description' => $article->meta_description,
                'published_at' => $article->published_at?->toIso8601String(),
                'updated_at' => $article->updated_at->toIso8601String(),
            ]);

        return response()->json(['website' => $website->only('name', 'slug', 'domain'), 'data' => $articles]);
    }

    private function imageUrl(?string $path): ?string
    {
        return $path ? asset('storage/'.$path) : null;
    }
}
