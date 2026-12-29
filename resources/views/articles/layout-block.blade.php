@php($type = $block['type'])
@php($label = ['heading' => 'Judul bagian', 'subheading' => 'Subjudul', 'paragraph' => 'Paragraf', 'image' => 'Foto dalam isi', 'table' => 'Judul kolom tabel', 'faq' => 'Pertanyaan FAQ'][$type])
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
    @elseif($type === 'table')
        @php($columns = $block['columns'] ?? '')
        @php($rows = $block['rows'] ?? '')
        <input class="form-input" id="{{ $inputId }}" name="{{ $name }}[columns]" maxlength="1000" value="{{ is_array($columns) ? implode(' | ', $columns) : $columns }}" placeholder="Parameter | Bordir | Sablon" data-table-columns>
        <label class="form-label mt-3" for="{{ $inputId }}-rows">Baris tabel</label>
        <textarea class="form-input" id="{{ $inputId }}-rows" name="{{ $name }}[rows]" rows="4" maxlength="10000" data-table-rows>{{ is_array($rows) ? implode("\n", array_map(fn ($row) => implode(' | ', $row), $rows)) : $rows }}</textarea>
        <p class="mt-1 text-xs text-slate-600">Pisahkan setiap sel dengan |. Tulis satu baris per baris teks.</p>
        @error('article_blocks.'.$index.'.rows')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
        <label class="form-label mt-3" for="{{ $inputId }}-caption">Keterangan tabel</label>
        <input class="form-input" id="{{ $inputId }}-caption" name="{{ $name }}[caption]" value="{{ $block['caption'] ?? '' }}" maxlength="300" data-block-caption>
    @elseif(in_array($type, ['heading', 'subheading', 'faq'], true))
        <input class="form-input" id="{{ $inputId }}" name="{{ $name }}[text]" value="{{ $block['text'] ?? '' }}" maxlength="180" required data-block-text>
        @if($type === 'faq')
            <label class="form-label mt-3" for="{{ $inputId }}-answer">Jawaban</label>
            <textarea class="form-input" id="{{ $inputId }}-answer" name="{{ $name }}[answer]" rows="3" maxlength="5000" required data-block-answer>{{ $block['answer'] ?? '' }}</textarea>
            @error('article_blocks.'.$index.'.answer')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
        @endif
    @else
        <textarea class="form-input ui-editor-text" id="{{ $inputId }}" name="{{ $name }}[text]" rows="4" maxlength="50000" required data-block-text>{{ $block['text'] ?? '' }}</textarea>
    @endif
    @error('article_blocks.'.$index.'.text')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
</div>
