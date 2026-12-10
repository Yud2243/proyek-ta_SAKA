@extends('layouts.app')

@section('title', $website->exists ? 'Edit website' : 'Tambah website')

@section('content')
    <a href="{{ route('websites.index') }}" class="ui-link mb-5"><span aria-hidden="true">←</span> Daftar website</a>
    <form method="POST" action="{{ $website->exists ? route('websites.update', $website) : route('websites.store') }}" class="ui-panel ui-form-card max-w-2xl">
        @csrf
        @if($website->exists) @method('PUT') @endif

        <x-content-field name="name" label="Nama website" required>
            <input class="form-input" id="name" name="name" value="{{ old('name', $website->name) }}" placeholder="Souvenir Pernikahan" maxlength="120" required>
        </x-content-field>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-content-field name="domain" label="Domain" required>
                <input class="form-input" id="domain" name="domain" value="{{ old('domain', $website->domain) }}" placeholder="souvenirpernikahan.web.id" maxlength="150" required>
            </x-content-field>
            <x-content-field name="slug" label="Nama di URL" hint="Gunakan huruf, angka, garis bawah, atau tanda hubung." required>
                <input class="form-input" id="slug" name="slug" value="{{ old('slug', $website->slug) }}" placeholder="souvenir-pernikahan" maxlength="100" aria-describedby="slug-hint @error('slug') slug-error @enderror" required>
            </x-content-field>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="flex w-fit items-center gap-2 text-sm font-semibold text-slate-700">
            <input class="h-4 w-4 accent-indigo-700" type="checkbox" name="is_active" value="1" @checked(old('is_active', $website->exists ? $website->is_active : true))> Website aktif
        </label>
        @if($website->exists)
            <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                <summary class="ui-disclosure">Pengaturan integrasi</summary>
                <div class="mt-4 space-y-3">
                    <div><p class="form-label">API key</p><code class="mt-1 block break-all text-xs text-slate-700">{{ $website->api_key }}</code></div>
                    <div><p class="form-label">Endpoint API</p><code class="mt-1 block break-all text-xs text-slate-700">/api/v1/sites/{{ $website->slug }}/products</code><code class="mt-1 block break-all text-xs text-slate-700">/api/v1/sites/{{ $website->slug }}/articles</code></div>
                    <label class="flex w-fit items-center gap-2 text-sm font-semibold text-rose-800"><input class="h-4 w-4 accent-rose-700" type="checkbox" name="regenerate_api_key" value="1"> Buat API key baru</label>
                </div>
            </details>
        @endif
        <button class="btn-primary" type="submit">{{ $website->exists ? 'Simpan perubahan' : 'Simpan website' }}</button>
    </form>

    @if($website->exists)
        @include('websites.repository', ['repository' => $website->repository])
    @endif
@endsection
