@php($useInternalPrice = $useInternalPrice ?? false)
@php($minimumPrice = $useInternalPrice ? $product->price : $product->public_price)
@php($maximumPrice = $useInternalPrice ? $product->price_max : $product->public_price_max)
@if($minimumPrice !== null)
    Rp{{ number_format((float) $minimumPrice, 0, ',', '.') }}@if($maximumPrice !== null) – Rp{{ number_format((float) $maximumPrice, 0, ',', '.') }}@endif
@else
    Harga belum ditampilkan
@endif
