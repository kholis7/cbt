@extends('layouts.portal')

@section('title', $pengumuman->exists ? 'Edit Pengumuman' : 'Buat Pengumuman')

@section('content')
    <form action="{{ $pengumuman->exists ? route('portal.announcements.update', $pengumuman) : route('portal.announcements.store') }}" method="POST" class="mx-auto max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($pengumuman->exists)
            @method('PUT')
        @endif
        <div>
            <h2 class="text-lg font-bold">{{ $pengumuman->exists ? 'Edit Pengumuman' : 'Buat Pengumuman' }}</h2>
            <p class="mt-1 text-sm text-slate-500">Pengumuman dapat dilihat pada dashboard portal.</p>
        </div>
        <div>
            <label for="judul" class="mb-1.5 block text-sm font-semibold">Judul</label>
            <input id="judul" name="judul" value="{{ old('judul', $pengumuman->judul) }}" maxlength="255" required
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            @error('judul')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="isi" class="mb-1.5 block text-sm font-semibold">Isi Pengumuman</label>
            <textarea id="isi" name="isi" rows="6" required
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('isi', $pengumuman->isi) }}</textarea>
            @error('isi')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="prioritas" class="mb-1.5 block text-sm font-semibold">Prioritas</label>
            <select id="prioritas" name="prioritas" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                <option value="Info" @selected(old('prioritas', $pengumuman->prioritas) === 'Info')>Info</option>
                <option value="Penting" @selected(old('prioritas', $pengumuman->prioritas) === 'Penting')>Penting</option>
            </select>
            @error('prioritas')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <a href="{{ route('portal.announcements.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">{{ $pengumuman->exists ? 'Simpan Perubahan' : 'Terbitkan' }}</button>
        </div>
    </form>
@endsection
