@extends('layouts.portal')

@section('title', 'Pengaturan Sistem')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    <form action="{{ route('portal.settings.system.update') }}" method="POST" class="mx-auto max-w-5xl space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        @csrf
        @method('PUT')
        <div>
            <h2 class="text-xl font-bold">Pengaturan Sistem</h2>
            <p class="mt-1 text-sm text-slate-500">Atur batas keamanan ujian dan provider AI yang akan dipakai modul generator soal.</p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="batas_fokus_detik" class="mb-1.5 block text-sm font-semibold">Batas Focus-Loss (detik)</label>
                <input id="batas_fokus_detik" name="batas_fokus_detik" type="number" min="1" max="65535" required
                    value="{{ old('batas_fokus_detik', $pengaturan->batas_fokus_detik) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('batas_fokus_detik')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="minimal_selesai_menit" class="mb-1.5 block text-sm font-semibold">Waktu Minimal Pengerjaan Bawaan (menit)</label>
                <input id="minimal_selesai_menit" name="minimal_selesai_menit" type="number" min="0" max="65535" required
                    value="{{ old('minimal_selesai_menit', $pengaturan->minimal_selesai_menit) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                <p class="mt-1 text-sm text-slate-500">Untuk jadwal baru. Isi 0 jika tanpa batas minimum.</p>
                @error('minimal_selesai_menit')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="durasi_token_menit" class="mb-1.5 block text-sm font-semibold">Masa Berlaku Token (menit)</label>
                <input id="durasi_token_menit" name="durasi_token_menit" type="number" min="1" max="65535" required
                    value="{{ old('durasi_token_menit', $pengaturan->durasi_token_menit) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('durasi_token_menit')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="maks_gagal_login" class="mb-1.5 block text-sm font-semibold">Maksimal Gagal Login</label>
                <input id="maks_gagal_login" name="maks_gagal_login" type="number" min="1" max="65535" required
                    value="{{ old('maks_gagal_login', $pengaturan->maks_gagal_login) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('maks_gagal_login')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="provider_ai" class="mb-1.5 block text-sm font-semibold">Provider AI</label>
                <select id="provider_ai" name="provider_ai" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @foreach (['Gemini 2.5 Pro', 'OpenAI GPT-4o', 'Claude Sonnet'] as $provider)
                        <option value="{{ $provider }}" @selected(old('provider_ai', $pengaturan->provider_ai === 'Claude 3.5 Sonnet' ? 'Claude Sonnet' : $pengaturan->provider_ai) === $provider)>{{ $provider }}</option>
                    @endforeach
                </select>
                @error('provider_ai')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-4">
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan Pengaturan</button>
        </div>
    </form>
@endsection
