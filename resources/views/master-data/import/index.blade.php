@extends('layouts.portal')

@section('title', 'Import Data Master')

@section('content')
    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <span class="inline-flex rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-800">Import Excel</span>
                    <h2 class="mt-3 text-2xl font-bold">Import Data Master</h2>
                    <p class="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600">
                        Unggah satu workbook .xlsx untuk mengimpor siswa, guru/admin, dan mata pelajaran sekaligus.
                        Seluruh sheet divalidasi lebih dahulu; jika ada baris bermasalah, tidak ada data yang disimpan.
                    </p>
                </div>
                <a href="{{ route('portal.master-data.import.template') }}" class="inline-flex shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-800 hover:bg-blue-100">
                    Unduh Template Excel
                </a>
            </div>

            @if (session('status'))
                <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('status_siswa'))
                <p class="mt-2 text-sm font-semibold text-slate-700">{{ session('status_siswa') }}</p>
            @endif
            @if ($errors->has('file'))
                <div class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-4 text-sm text-red-800" role="alert">
                    <p class="font-semibold">Impor dibatalkan. Periksa kesalahan berikut:</p>
                    <ul class="mt-2 list-inside list-disc space-y-1">
                        @foreach ($errors->get('file') as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('portal.master-data.import.store') }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                @csrf
                <div>
                    <label for="file" class="mb-1.5 block text-sm font-semibold">File Excel (.xlsx)</label>
                    <input id="file" name="file" type="file" accept=".xlsx"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:font-semibold file:text-blue-700">
                    <p class="mt-1 text-xs text-slate-500">Maksimal ukuran 10 MB dan maksimal 2.000 baris data per sheet.</p>
                </div>
                <div>
                    <label for="foto_zip" class="mb-1.5 block text-sm font-semibold">ZIP Foto Peserta (opsional)</label>
                    <input id="foto_zip" name="foto_zip" type="file" accept=".zip" class="block w-full rounded-lg border border-slate-300 bg-white p-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Excel dan ZIP boleh diunggah sendiri-sendiri atau bersamaan. ZIP saja langsung memasang foto yang cocok dan menyimpan sisanya untuk impor Excel berikutnya.</p>
                    @error('foto_zip')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
                        Validasi & Import
                    </button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <h3 class="text-lg font-bold">Format workbook</h3>
            <p class="mt-1 text-sm text-slate-600">Nama sheet dan judul kolom harus sama dengan template. Baris pertama setiap sheet adalah judul kolom.</p>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Nama Sheet</th>
                            <th class="px-4 py-3 font-semibold">Kolom</th>
                            <th class="px-4 py-3 font-semibold">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold">Data_Siswa</td>
                            <td class="px-4 py-3 font-mono text-xs">no_peserta, nama, kelas, sesi, ruangan, username, password, id_server, status_aktif, password_tampil, foto</td>
                            <td class="px-4 py-3">Impor ulang mencocokkan no_peserta. Biarkan password dan foto kosong untuk mempertahankan data lama. Password wajib untuk siswa baru. Kosongkan baris Data_Guru dan Data_Pelajaran jika hanya memperbarui siswa.</td>
                        </tr>
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold">Data_Guru</td>
                            <td class="px-4 py-3 font-mono text-xs">nip, nama, username, password, level_akses</td>
                            <td class="px-4 py-3">level_akses harus Admin atau Guru. Akun yang diimpor berstatus Aktif.</td>
                        </tr>
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold">Data_Pelajaran</td>
                            <td class="px-4 py-3 font-mono text-xs">kode_mapel, nama_mapel</td>
                            <td class="px-4 py-3">Kode yang sudah ada atau berulang di workbook akan ditolak.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul class="mt-4 list-inside list-disc space-y-1 text-sm text-slate-600">
                <li>Kata sandi minimal 8 karakter dan langsung disimpan dalam bentuk hash.</li>
                <li>Username harus unik untuk seluruh akun; nomor peserta dan NIP juga harus unik.</li>
                <li>Satu baris bermasalah membatalkan seluruh impor. Impor hanya menambahkan data, tidak memperbarui data yang sudah ada.</li>
                <li>Gunakan format teks untuk kode/nomor agar angka nol di depan tidak hilang.</li>
            </ul>
        </section>
    </div>
@endsection
