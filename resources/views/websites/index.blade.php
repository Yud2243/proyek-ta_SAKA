@extends('layouts.app')

@section('title', 'Kelola website')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Atur website yang tampil di dashboard.</p>
        <a href="{{ route('websites.create') }}" class="btn-primary"><span aria-hidden="true">+</span> Tambah website</a>
    </div>
    <section class="ui-panel ui-list-panel" aria-label="Daftar website">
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
                                    <a href="{{ route('sites.show', ['site' => $website->slug]) }}" class="flex min-w-0 items-center gap-3 rounded-lg">
                                        <span class="ui-monogram" aria-hidden="true">{{ mb_substr($website->name, 0, 1) }}</span>
                                        <span class="min-w-0"><span class="block break-words font-bold text-sky-800">{{ $website->name }}</span><span class="block break-words text-xs text-slate-600">{{ $website->domain }}</span></span>
                                    </a>
                                </td>
                                <td data-label="Status"><span class="ui-pill {{ $website->is_active ? 'ui-pill-active' : '' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $website->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td data-label="Aksi" class="text-right">
                                    <div class="inline-flex items-center gap-2 whitespace-nowrap">
                                        <a href="{{ route('websites.edit', $website) }}" class="rounded-lg bg-sky-50 px-3 py-2 font-bold text-sky-800 hover:bg-sky-100">Edit</a>
                                        <form method="POST" action="{{ route('websites.destroy', $website) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" onclick="return confirm('Hapus website ini? Konten yang terhubung akan dilepas.')" class="rounded-lg px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                        </form>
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
