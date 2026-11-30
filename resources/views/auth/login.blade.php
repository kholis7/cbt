<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $namaSekolah = $identitasSekolah?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU';
    @endphp
    <title>Masuk | {{ $namaSekolah }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <main class="flex min-h-screen items-center justify-center p-4">
        <div class="grid w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl md:grid-cols-5">
            <section class="relative flex flex-col justify-between overflow-hidden bg-slate-900 p-7 text-white md:col-span-2">
                <div class="flex flex-1 flex-col items-center justify-center text-center">
                    @if ($identitasSekolah?->logo_path)
                        <img src="{{ asset('storage/'.$identitasSekolah->logo_path) }}" alt="Logo {{ $namaSekolah }}" class="mb-5 h-24 w-24 object-contain">
                    @else
                        <div class="mb-5 flex h-24 w-24 items-center justify-center rounded-2xl border border-blue-400/30 bg-blue-600 text-3xl font-extrabold tracking-tight text-white shadow-lg" role="img" aria-label="Logo sekolah default">YP</div>
                    @endif
                    <h1 class="mb-2 max-w-full text-2xl font-extrabold leading-snug tracking-tight">
                        {{ $namaSekolah }}
                    </h1>
                    <p class="text-sm leading-relaxed text-slate-400">
                        Portal terpadu untuk Proktor, Guru Mata Pelajaran, dan Siswa.
                    </p>
                </div>
                <div class="mt-8 space-y-2.5 border-t border-slate-800 pt-6 text-xs text-slate-300">
                    <p><span class="mr-2 text-amber-400">●</span> Token ujian dan terjadwal</p>
                    <p><span class="mr-2 text-emerald-400">●</span> Autosave dan perlindungan fokus</p>
                    <p><span class="mr-2 text-blue-400">●</span> Enam tipe soal dan generator AI</p>
                </div>
            </section>

            <section class="flex flex-col justify-center p-7 sm:p-9 md:col-span-3">
                <div class="mb-6 text-center uppercase">
                    <h2 class="text-xl font-bold">Masuk ke Portal CBT</h2>
                    <p class="mt-1 text-sm text-slate-500">Masukkan username dan kata sandi akun Anda.</p>
                </div>

                @if ($errors->has('username'))
                    <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        {{ $errors->first('username') }}
                    </div>
                @endif

                <form action="{{ route('login.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="username" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-600">
                            Username / NIS / NIP
                        </label>
                        <input
                            id="username"
                            name="username"
                            type="text"
                            value="{{ old('username') }}"
                            autocomplete="username"
                            required
                            autofocus
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-600"
                            placeholder="Masukkan username"
                        >
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-600">
                            Kata Sandi
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-600"
                            placeholder="Masukkan kata sandi"
                        >
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                        Ingat saya
                    </label>
                    <button type="submit" class="flex w-full items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:ring-offset-2">
                        Masuk Sekarang
                    </button>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
