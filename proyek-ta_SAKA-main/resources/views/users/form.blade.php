@extends('layouts.app')

@section('title', $user->exists ? 'Edit pengguna' : 'Tambah pengguna')

@section('content')
    @php($selectedWebsiteIds = old('website_ids', $user->exists ? $user->websites->pluck('id')->all() : []))
    @php($selectedPermissions = old('permissions', $permissionsByWebsite))
    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="ui-form-grid max-w-5xl">
        @csrf @if($user->exists) @method('PUT') @endif
        <div class="ui-user-form-actions" role="group" aria-label="Tindakan formulir pengguna">
            <a href="{{ route('users.index') }}" class="btn-secondary">Batal</a>
            <button class="btn-primary" type="submit">{{ $user->exists ? 'Simpan perubahan' : 'Simpan dan selesai' }}</button>
        </div>
        <section class="ui-panel ui-form-card">
            <div>
                <label class="form-label" for="name">Nama</label>
                <input class="form-input" id="name" name="name" value="{{ old('name', $user->name) }}" required>
            </div>
            <div>
                <label class="form-label" for="email">Email</label>
                <input class="form-input" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="password">Kata sandi {{ $user->exists ? '(kosongkan bila tidak diubah)' : '' }}</label>
                    <input class="form-input" type="password" id="password" name="password" {{ $user->exists ? '' : 'required' }}>
                </div>
                <div>
                    <label class="form-label" for="password_confirmation">Konfirmasi kata sandi</label>
                    <input class="form-input" type="password" id="password_confirmation" name="password_confirmation" {{ $user->exists ? '' : 'required' }}>
                </div>
            </div>
        </section>
        <aside class="space-y-5">
            <section class="ui-panel p-5">
                <label class="form-label" for="role">Peran</label>
                <select class="form-input" id="role" name="role">
                    <option value="admin" @selected(old('role', $user->role ?: 'admin') === 'admin')>Admin</option>
                    <option value="super_admin" @selected(old('role', $user->role) === 'super_admin')>Super Admin</option>
                </select>
                <p class="mt-2 text-xs leading-5 text-slate-500">Pilih website dan permission khusus untuk akun Admin.</p>
            </section>
            <section class="ui-panel p-5">
                <p class="form-label">Akses dan permission website</p>
                <div class="mt-3 space-y-4">
                    @forelse($websites as $website)
                        <fieldset class="rounded-xl border border-slate-200 p-3">
                            <legend class="px-1 text-sm font-semibold text-slate-800">{{ $website->name }}</legend>
                            <label class="flex cursor-pointer items-start gap-2 rounded-lg p-2 hover:bg-slate-50">
                                <input class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" type="checkbox" name="website_ids[]" value="{{ $website->id }}" @checked(in_array($website->id, $selectedWebsiteIds))>
                                <span>
                                    <span class="block text-sm font-medium text-slate-700">Berikan akses ke website</span>
                                    <span class="block text-xs text-slate-500">{{ $website->domain }}</span>
                                </span>
                            </label>
                            <div class="mt-2 grid gap-2 border-t border-slate-100 pt-3 sm:grid-cols-2">
                                @foreach($permissionOptions as $permission => $label)
                                    <label class="flex cursor-pointer items-start gap-2 rounded-md p-1.5 text-sm text-slate-700 hover:bg-slate-50">
                                        <input class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" type="checkbox" name="permissions[{{ $website->id }}][]" value="{{ $permission }}" @checked(in_array($permission, $selectedPermissions[$website->id] ?? [], true))>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @empty
                        <p class="text-sm text-slate-500">Belum ada website.</p>
                    @endforelse
                </div>
            </section>
        </aside>
    </form>
@endsection
