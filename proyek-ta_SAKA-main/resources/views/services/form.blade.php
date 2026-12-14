@extends('layouts.app')

@section('title', $service->exists ? 'Edit layanan' : 'Tambah layanan')

@section('content')
    <a href="{{ route('sites.services.index', ['site' => $site]) }}" class="ui-link mb-4">← Layanan {{ $site->name }}</a>

    <form method="POST" action="{{ $service->exists ? route('sites.services.update', ['site' => $site, 'service' => $service]) : route('sites.services.store', ['site' => $site]) }}" class="ui-form-grid">
        @csrf
        @if($service->exists) @method('PUT') @endif

        <section class="ui-panel ui-form-card" aria-label="Detail layanan">
            <x-content-field name="name" label="Nama layanan" required>
                <input class="form-input ui-editor-title" id="name" name="name" value="{{ old('name', $service->name) }}" maxlength="180" required>
            </x-content-field>
            <x-content-field name="description" label="Deskripsi layanan" required>
                <textarea class="form-input ui-editor-text" rows="7" id="description" name="description" maxlength="10000" required>{{ old('description', $service->description) }}</textarea>
            </x-content-field>
        </section>

        <aside class="ui-panel ui-form-card ui-editor-publish">
            <h2 class="ui-panel-title">{{ $site->name }}</h2>
            @if($canPublish)
                <x-content-field name="status" label="Status" hint="Pilih Publikasi untuk menampilkan layanan di halaman Layanan website.">
                    <select class="form-input" id="status" name="status" aria-describedby="status-hint">
                        <option value="draft" @selected(old('status', $service->status ?? 'draft') === 'draft')>Draft SAKA</option>
                        <option value="published" @selected(old('status', $service->status) === 'published')>Publikasi</option>
                    </select>
                </x-content-field>
            @else
                <input type="hidden" name="status" value="draft">
                <p class="text-sm text-slate-600">Layanan disimpan sebagai draft.</p>
            @endif
            <button class="btn-primary w-full" type="submit">Simpan layanan</button>
        </aside>
    </form>
@endsection
