@extends('layouts.portal')

@section('title', ($level->exists ? 'Edit' : 'Tambah').' Level')

@section('content')
    <form action="{{ $level->exists ? route('portal.master-data.levels.update', $level) : route('portal.master-data.levels.store') }}" method="POST" class="mx-auto max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($level->exists)
            @method('PUT')
        @endif

        <div>
            <label for="kode" class="mb-1.5 block text-sm font-semibold">Kode Level</label>
            <input id="kode" name="kode" value="{{ old('kode', $level->kode) }}" maxlength="10" required
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            @error('kode')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="nama" class="mb-1.5 block text-sm font-semibold">Nama Level</label>
            <input id="nama" name="nama" value="{{ old('nama', $level->nama) }}" maxlength="255" required
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            @error('nama')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <input type="hidden" name="status_aktif" value="0">
            <label class="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" name="status_aktif" value="1" @checked((bool) old('status_aktif', $level->status_aktif))
                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                Level aktif
            </label>
            @error('status_aktif')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <a href="{{ route('portal.master-data.levels.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan</button>
        </div>
    </form>
@endsection
