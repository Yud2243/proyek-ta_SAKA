@extends('layouts.app')

@section('title', 'Pengguna & akses')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Atur akun dan website yang bisa mereka kelola.</p>
        <a href="{{ route('users.create') }}" class="btn-primary"><span aria-hidden="true">+</span> Tambah pengguna</a>
    </div>
    <section class="ui-panel" aria-label="Daftar pengguna">
        @if($users->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-slate-600">Belum ada pengguna.</p>
        @else
            <div class="overflow-x-auto">
                <table class="ui-table ui-content-table" role="table">
                    <thead><tr><th scope="col">Pengguna</th><th scope="col">Peran</th><th scope="col">Akses website</th><th scope="col" class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($users as $user)
                            <tr>
                                <td>
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="ui-monogram" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                                        <div class="min-w-0"><p class="break-words font-bold text-slate-900">{{ $user->name }}</p><p class="break-words text-xs text-slate-600">{{ $user->email }}</p></div>
                                    </div>
                                </td>
                                <td data-label="Peran"><span class="ui-pill {{ $user->isSuperAdmin() ? '!bg-indigo-50 !text-indigo-800' : '' }}">{{ $user->isSuperAdmin() ? 'Super Admin' : 'Admin' }}</span>@if($user->trashed()) <span class="ui-pill">Diarsipkan</span>@endif</td>
                                <td data-label="Akses website" class="text-slate-700"><span>{{ $user->isSuperAdmin() ? 'Seluruh website' : ($user->websites->pluck('name')->join(', ') ?: 'Belum diberikan akses') }}</span></td>
                                <td data-label="Aksi" class="text-right">
                                    <div class="inline-flex items-center gap-2 whitespace-nowrap">
                                        @if($user->trashed())
                                            <form method="POST" action="{{ route('users.restore', $user) }}">
                                                @csrf
                                                @method('PUT')
                                                <button class="btn-secondary">Pulihkan</button>
                                            </form>
                                        @else
                                            <a href="{{ route('users.edit', $user) }}" class="rounded-lg bg-indigo-50 px-3 py-2 font-bold text-indigo-800 hover:bg-indigo-100">Edit</a>
                                            @unless($user->is(auth()->user()))
                                                <form method="POST" action="{{ route('users.destroy', $user) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" onclick="return confirm('Arsipkan akun ini dan cabut token API-nya?')" class="rounded-lg px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50">Arsipkan</button>
                                                </form>
                                            @endunless
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())<div class="border-t border-slate-100 px-5 py-4">{{ $users->links() }}</div>@endif
        @endif
    </section>
@endsection
