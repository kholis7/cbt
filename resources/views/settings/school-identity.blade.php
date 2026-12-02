@extends('layouts.portal')

@section('title', 'Identitas Sekolah')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    <form action="{{ route('portal.settings.school-identity.update') }}" method="POST" enctype="multipart/form-data" class="mx-auto max-w-5xl space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        @csrf
        @method('PUT')
        <div>
            <h2 class="text-xl font-bold">Identitas Sekolah</h2>
            <p class="mt-1 text-sm text-slate-500">Informasi ini akan digunakan pada tampilan dan dokumen resmi sekolah.</p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="nama_sekolah" class="mb-1.5 block text-sm font-semibold">Nama Sekolah</label>
                <input id="nama_sekolah" name="nama_sekolah" value="{{ old('nama_sekolah', $identitas->nama_sekolah) }}" maxlength="255" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('nama_sekolah')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="npsn" class="mb-1.5 block text-sm font-semibold">NPSN</label>
                <input id="npsn" name="npsn" value="{{ old('npsn', $identitas->npsn) }}" maxlength="20"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('npsn')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="email" class="mb-1.5 block text-sm font-semibold">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $identitas->email) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('email')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label for="alamat" class="mb-1.5 block text-sm font-semibold">Alamat</label>
                <textarea id="alamat" name="alamat" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('alamat', $identitas->alamat) }}</textarea>
                @error('alamat')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="kota" class="mb-1.5 block text-sm font-semibold">Kota/Kabupaten</label>
                <input id="kota" name="kota" value="{{ old('kota', $identitas->kota) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('kota')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="tahun_ajaran" class="mb-1.5 block text-sm font-semibold">Tahun Ajaran</label>
                <input id="tahun_ajaran" name="tahun_ajaran" value="{{ old('tahun_ajaran', $identitas->tahun_ajaran) }}" maxlength="20" placeholder="2026/2027"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('tahun_ajaran')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="semester" class="mb-1.5 block text-sm font-semibold">Semester</label>
                <select id="semester" name="semester" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    <option value="">Pilih semester</option>
                    <option value="Ganjil" @selected(old('semester', $identitas->semester) === 'Ganjil')>Ganjil</option>
                    <option value="Genap" @selected(old('semester', $identitas->semester) === 'Genap')>Genap</option>
                </select>
                @error('semester')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="id_server" class="mb-1.5 block text-sm font-semibold">ID Server</label>
                <input id="id_server" name="id_server" value="{{ old('id_server', $identitas->id_server) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('id_server')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="nama_kepsek" class="mb-1.5 block text-sm font-semibold">Nama Kepala Sekolah</label>
                <input id="nama_kepsek" name="nama_kepsek" value="{{ old('nama_kepsek', $identitas->nama_kepsek) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('nama_kepsek')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="nip_kepsek" class="mb-1.5 block text-sm font-semibold">NIP Kepala Sekolah</label>
                <input id="nip_kepsek" name="nip_kepsek" value="{{ old('nip_kepsek', $identitas->nip_kepsek) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('nip_kepsek')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="nama_proktor" class="mb-1.5 block text-sm font-semibold">Nama Proktor</label>
                <input id="nama_proktor" name="nama_proktor" value="{{ old('nama_proktor', $identitas->nama_proktor) }}" maxlength="255"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                @error('nama_proktor')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="wakasek_kurikulum_id" class="mb-1.5 block text-sm font-semibold">Wakasek Kurikulum</label>
                <select id="wakasek_kurikulum_id" name="wakasek_kurikulum_id" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    <option value="">Belum ditentukan</option>
                    @foreach ($teachers as $teacher)
                        <option value="{{ $teacher->id }}" @selected((string) old('wakasek_kurikulum_id', $identitas->wakasek_kurikulum_id) === (string) $teacher->id)>
                            {{ $teacher->nama }}{{ $teacher->nip ? ' - '.$teacher->nip : '' }}
                        </option>
                    @endforeach
                </select>
                @error('wakasek_kurikulum_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="logo" class="mb-1.5 block text-sm font-semibold">Logo Sekolah</label>
                @if ($identitas->logo_path)
                    <img src="{{ asset('storage/'.$identitas->logo_path) }}" alt="Logo sekolah saat ini" class="mb-3 h-20 w-20 rounded-lg border border-slate-200 bg-white object-contain p-1">
                @endif
                <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp"
                    class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:font-semibold file:text-blue-700">
                <p class="mt-1 text-xs text-slate-500">JPG, PNG, atau WebP, maksimal 2 MB. Unggah file baru untuk mengganti.</p>
                @error('logo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="logo_tut_wuri" class="mb-1.5 block text-sm font-semibold">Logo Tut Wuri / Dinas Pendidikan</label>
                @if ($identitas->logo_tut_wuri_path)
                    <img src="{{ asset('storage/'.$identitas->logo_tut_wuri_path) }}" alt="Logo Tut Wuri / Dinas Pendidikan saat ini" class="mb-3 h-20 w-20 rounded-lg border border-slate-200 bg-white object-contain p-1">
                @endif
                <input id="logo_tut_wuri" name="logo_tut_wuri" type="file" accept=".jpg,.jpeg,.png,.webp"
                    class="block w-full rounded-lg border border-slate-300 p-2 text-sm">
                <p class="mt-1 text-xs text-slate-500">Opsional. JPG, PNG, atau WebP, maksimal 2 MB. Dipakai pada kop Daftar Hadir.</p>
                @error('logo_tut_wuri')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="ttd_kepsek" class="mb-1.5 block text-sm font-semibold">Tanda Tangan Kepala Sekolah</label>
                @if ($identitas->ttd_kepsek_path)
                    <img src="{{ asset('storage/'.$identitas->ttd_kepsek_path) }}" alt="Tanda tangan kepala sekolah saat ini" class="mb-3 h-20 w-32 rounded-lg border border-slate-200 bg-white object-contain p-1">
                @endif
                <input id="ttd_kepsek" name="ttd_kepsek" type="file" accept=".jpg,.jpeg,.png,.webp"
                    class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:font-semibold file:text-blue-700">
                <p class="mt-1 text-xs text-slate-500">JPG, PNG, atau WebP, maksimal 2 MB. Unggah file baru untuk mengganti.</p>
                @error('ttd_kepsek')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-4">
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan Identitas</button>
        </div>
    </form>
@endsection
