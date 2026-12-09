@php($useInternalPrice = $useInternalPrice ?? false)
@php($prices = $product->publicPrices($placement ?? null))
@php($minimumPrice = $useInternalPrice ? $product->price : $prices['price'])
@php($maximumPrice = $useInternalPrice ? $product->price_max : $prices['price_max'])
@if($minimumPrice !== null)
    Rp{{ number_format((float) $minimumPrice, 0, ',', '.') }}@if($maximumPrice !== null) – Rp{{ number_format((float) $maximumPrice, 0, ',', '.') }}@endif
@else
    Harga belum ditampilkan
@endif
