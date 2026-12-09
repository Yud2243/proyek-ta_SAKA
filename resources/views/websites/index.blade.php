@extends('layouts.app')

@section('title', 'Kelola website')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Atur website yang tampil di dashboard.</p>
        <a href="{{ route('websites.create') }}" class="btn-primary"><span aria-hidden="true">+</span> Tambah website</a>
    </div>
    <section class="ui-panel" aria-label="Daftar website">
        @if($websites->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-slate-600">Belum ada website terdaftar.</p>
        @else
            <div class="overflow-x-auto">
                <table class="ui-table ui-content-table" role="table">
                    <thead><tr><th scope="col">Website</th><th scope="col">Status</th><th scope="col" class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($websites as $website)
                            <tr>
                                <td>
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="ui-monogram" aria-hidden="true">{{ mb_substr($website->name, 0, 1) }}</span>
                                        <span class="min-w-0">
                                            @if($website->trashed())
                                                <span class="block break-words font-bold">{{ $website->name }}</span>
                                            @else
                                                <a href="{{ route('sites.show', ['site' => $website->slug]) }}" class="block break-words font-bold text-indigo-800">{{ $website->name }}</a>
                                            @endif
                                            <span class="block break-words text-xs text-slate-600">{{ $website->domain }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td data-label="Status"><span class="ui-pill {{ $website->is_active && !$website->trashed() ? 'ui-pill-active' : '' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $website->trashed() ? 'Diarsipkan' : ($website->is_active ? 'Aktif' : 'Nonaktif') }}</span></td>
                                <td data-label="Aksi" class="text-right">
                                    <div class="inline-flex items-center gap-2 whitespace-nowrap">
                                        @if($website->trashed())
                                            <form method="POST" action="{{ route('websites.restore', $website) }}">
                                                @csrf
                                                @method('PUT')
                                                <button class="btn-secondary">Pulihkan</button>
                                            </form>
                                        @else
                                            <a href="{{ route('websites.edit', $website) }}" class="rounded-lg bg-indigo-50 px-3 py-2 font-bold text-indigo-800 hover:bg-indigo-100">Edit</a>
                                            <form method="POST" action="{{ route('websites.destroy', $website) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" onclick="return confirm('Arsipkan website dan hentikan akses API publik?')" class="rounded-lg px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50">Arsipkan</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($websites->hasPages())<div class="border-t border-slate-100 px-5 py-4">{{ $websites->links() }}</div>@endif
        @endif
    </section>
@endsection
