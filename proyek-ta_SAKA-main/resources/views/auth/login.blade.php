<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk · SAKA Hub</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui-app-shell grid min-h-screen place-items-center p-4 sm:p-8">
    <main class="grid w-full max-w-[64rem] gap-3 lg:grid-cols-2">
        <div class="ui-login-brand min-h-[33rem]" style="--login-artwork: url('{{ asset('images/login-trees.png') }}')">
            <div class="ui-brand text-xl"><span class="ui-brand-mark" aria-hidden="true">S</span> SAKA Hub</div>
            <p class="max-w-sm text-4xl font-extrabold leading-tight tracking-tight">Kelola produk dan artikel di satu tempat.</p>
        </div>
        <div class="ui-panel flex min-h-[28rem] flex-col justify-center px-6 py-10 sm:px-12 lg:px-14">
            <div class="ui-brand mb-8 lg:hidden"><span class="ui-brand-mark" aria-hidden="true">S</span> SAKA Hub</div>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-950">Masuk ke dashboard</h1>
            @if(session('login_session_expired'))
                <p role="status" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Sesi login berakhir. Masukkan kembali email dan kata sandi.
                </p>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5">
                @csrf
                <div>
                    <label class="form-label" for="email">Email</label>
                    <input class="form-input" type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror required>
                    @error('email')<p id="email-error" role="alert" class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label" for="password">Kata sandi</label>
                    <div class="relative">
                        <input class="form-input pr-28" type="password" id="password" name="password" autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror required>
                        <button type="button" hidden class="absolute inset-y-1.5 right-1.5 rounded-md px-2.5 text-xs font-bold text-sky-800 hover:bg-sky-50" data-password-toggle aria-controls="password">Tampilkan</button>
                    </div>
                    @error('password')<p id="password-error" class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror
                </div>
                <label class="flex w-fit items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="h-4 w-4 accent-sky-700"> Ingat saya
                </label>
                <button class="btn-primary w-full" type="submit">Masuk</button>
            </form>
        </div>
    </main>
</body>
</html>
