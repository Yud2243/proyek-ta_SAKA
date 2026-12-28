<div class="grid gap-4 sm:grid-cols-2">
    <x-content-field name="article_author" label="Nama penulis">
        <input class="form-input" id="article_author" name="article_author" maxlength="120" value="{{ old('article_author', $template['author'] ?? '') }}">
    </x-content-field>
    <x-content-field name="article_author_photo" label="Foto penulis">
        <input class="form-input" id="article_author_photo" name="article_author_photo" type="file" accept="image/jpeg,image/png,image/webp" data-saved-src="{{ empty($template['author_photo']) ? '' : asset('storage/'.$template['author_photo']) }}">
    </x-content-field>
</div>
<x-content-field name="article_author_bio" label="Profil singkat penulis">
    <textarea class="form-input" id="article_author_bio" name="article_author_bio" maxlength="500" rows="2">{{ old('article_author_bio', $template['author_bio'] ?? '') }}</textarea>
</x-content-field>
