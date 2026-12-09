<details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" @if($errors->has('editorial_metadata.*')) open @endif>
    <summary class="ui-disclosure">Metadata editorial dan data terstruktur</summary>
    <div class="mt-4 space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach(\App\Support\ArticleMetadata::TEXT_FIELDS as $field => $label)
                <div>
                    <label class="form-label" for="editorial-{{ $field }}">{{ $label }}</label>
                    <input class="form-input" id="editorial-{{ $field }}" name="editorial_metadata[{{ $field }}]" maxlength="255" value="{{ old('editorial_metadata.'.$field, $metadata[$field] ?? '') }}">
                </div>
            @endforeach
            @foreach(['keywords' => 'Kata kunci', 'tags' => 'Tag'] as $field => $label)
                @php($value = old('editorial_metadata.'.$field, $metadata[$field] ?? []))
                <div>
                    <label class="form-label" for="editorial-{{ $field }}">{{ $label }}</label>
                    <textarea class="form-input" rows="2" id="editorial-{{ $field }}" name="editorial_metadata[{{ $field }}]" placeholder="Pisahkan dengan koma atau baris">{{ is_array($value) ? implode("\n", $value) : $value }}</textarea>
                </div>
            @endforeach
        </div>
        @foreach([
            'internal_links' => ['Tautan internal', '[{"label":"Lihat katalog","url":"/produk"}]'],
            'faq' => ['FAQ', '[{"question":"Berapa lama pengerjaan?","answer":"Tanyakan estimasi ke tim SAKA."}]'],
            'json_ld' => ['JSON-LD', '{"@context":"https://schema.org","@type":"Article","headline":"Judul artikel"}'],
        ] as $field => [$label, $example])
            @php($value = old('editorial_metadata.'.$field, $metadata[$field] ?? null))
            <div>
                <label class="form-label" for="editorial-{{ $field }}">{{ $label }}</label>
                <textarea class="form-input font-mono" rows="4" id="editorial-{{ $field }}" name="editorial_metadata[{{ $field }}]" spellcheck="false" placeholder="{{ $example }}">{{ is_array($value) ? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value }}</textarea>
            </div>
        @endforeach
        @foreach($errors->get('editorial_metadata.*') as $fieldErrors)
            @foreach($fieldErrors as $error)
                <p class="text-sm text-rose-700" role="alert">{{ $error }}</p>
            @endforeach
        @endforeach
    </div>
</details>
