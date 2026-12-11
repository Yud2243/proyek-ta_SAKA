@php($type = $block['type'])
@php($label = ['heading' => 'Subjudul', 'paragraph' => 'Paragraf', 'image' => 'Foto dalam isi'][$type])
@php($name = 'article_blocks['.$index.']')
@php($inputId = 'article-block-'.$index)
<div class="ui-article-block" data-article-block="{{ $type }}" data-block-key="{{ $index }}">
    <input type="hidden" name="{{ $name }}[type]" value="{{ $type }}">
    <div class="ui-article-block-header">
        <label class="form-label" for="{{ $inputId }}">{{ $label }}</label>
        <div class="ui-article-block-actions" data-block-actions hidden>
            <button type="button" data-block-action="up" aria-label="Naikkan bagian">↑</button>
            <button type="button" data-block-action="down" aria-label="Turunkan bagian">↓</button>
            <button type="button" data-block-action="remove" aria-label="Hapus bagian">Hapus</button>
        </div>
    </div>
    @if($type === 'image')
        @if($photo)<input type="hidden" name="{{ $name }}[existing]" value="{{ $photo }}">@endif
        <div class="ui-article-inline-photo mt-2" data-article-photo @unless($photo) hidden @endunless>
            <img data-photo-image @if($photo) src="{{ asset('storage/'.$photo) }}" @else hidden @endif alt="Foto isi artikel">
        </div>
        <input class="form-input" id="{{ $inputId }}" name="{{ $name }}[photo]" type="file" accept="image/jpeg,image/png,image/webp" data-photo-input data-saved-src="{{ $photo ? asset('storage/'.$photo) : '' }}" @unless($photo) required @endunless>
        @error('article_blocks.'.$index.'.photo')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
        <label class="form-label mt-3" for="{{ $inputId }}-caption">Keterangan foto</label>
        <input class="form-input" id="{{ $inputId }}-caption" name="{{ $name }}[caption]" value="{{ $block['caption'] ?? '' }}" maxlength="300" data-block-caption>
        @error('article_blocks.'.$index.'.caption')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
    @elseif($type === 'heading')
        <input class="form-input" id="{{ $inputId }}" name="{{ $name }}[text]" value="{{ $block['text'] ?? '' }}" maxlength="180" required data-block-text>
    @else
        <textarea class="form-input ui-editor-text" id="{{ $inputId }}" name="{{ $name }}[text]" rows="4" maxlength="50000" required data-block-text>{{ $block['text'] ?? '' }}</textarea>
    @endif
    @error('article_blocks.'.$index.'.text')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
</div>
