@props(['path' => null, 'alt' => '', 'placeholder' => null, 'loading' => 'lazy'])

<div {{ $attributes }} @if($path) data-animated-content-photo @endif>
    @if($path)
        <img src="{{ asset('storage/'.$path) }}" alt="{{ $alt }}" loading="{{ $loading }}" decoding="async">
    @elseif($placeholder)
        <span class="ui-monogram" aria-hidden="true">{{ $placeholder }}</span>
    @endif
</div>
