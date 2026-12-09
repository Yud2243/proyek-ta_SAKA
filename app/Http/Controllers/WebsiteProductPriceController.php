<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\Product;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WebsiteProductPriceController extends Controller
{
    use RecordsActivity;

    public function update(Request $request, Website $website, Product $product)
    {
        $user = $request->user();
        abort_unless($website->is_active && $user->hasWebsitePermission($website, 'update_price'), 403);
        $product = $website->products()->whereKey($product->getKey())->firstOrFail();
        abort_if($product->status === 'published' && ! $user->hasWebsitePermission($website, 'publish_catalog'), 403);

        $data = $request->validateWithBag('sitePrice', [
            'site_price_mode' => ['required', Rule::in(array_keys(Product::PUBLIC_PRICE_MODES))],
            'site_price' => ['exclude_unless:site_price_mode,override', 'required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'site_price_max' => ['exclude_unless:site_price_mode,override', 'nullable', 'numeric', 'gte:site_price', 'max:9999999999999.99'],
        ]);
        $website->products()->updateExistingPivot($product->getKey(), [
            'public_price_mode' => $data['site_price_mode'],
            'public_price_override' => $data['site_price'] ?? null,
            'public_price_max_override' => $data['site_price_max'] ?? null,
        ]);
        $this->recordActivity('update_site_price', $product, "Memperbarui pengaturan harga publik {$product->name} untuk {$website->name}.", website: $website);

        if ($request->expectsJson()) {
            $product = $website->products()->whereKey($product->getKey())->firstOrFail();
            return response()->json(['data' => ['mode' => $data['site_price_mode']] + $product->publicPrices($product->pivot)]);
        }

        return back()->with('success', 'Harga publik website tersimpan.');
    }
}
