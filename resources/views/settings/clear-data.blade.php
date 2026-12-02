@extends('layouts.portal')

@section('title', 'Kosongkan Data')

@section('content')
    <section class="mx-auto max-w-5xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h2 class="text-xl font-bold">Kosongkan Data</h2>
        <p class="mt-2 text-sm text-slate-600">Pilih satu atau beberapa kategori. Buat cadangan sebelum melanjutkan. Akun Admin dan bank soal tetap dilindungi. Kategori yang masih dirujuk akan membatalkan seluruh pilihan, kecuali riwayat siswa yang Anda izinkan untuk ikut dihapus.</p>
        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-600">
            <li><strong>Jadwal Ujian</strong> menghapus semua jadwal beserta pendaftaran, jawaban, dan nilai pesertanya.</li>
            <li><strong>Data Nilai</strong> mengosongkan nilai non-esai, nilai esai, total nilai, dan skor koreksi esai. Jadwal, pendaftaran, dan jawaban peserta tetap tersimpan jika hanya kategori ini yang dipilih.</li>
        </ul>
        @if (session('status_kosongkan'))
            <p role="status" class="mt-3 text-sm font-semibold text-emerald-700">{{ session('status_kosongkan') }}</p>
        @endif
        @if ($errors->kosongkan->any())
            <ul role="alert" class="mt-3 list-inside list-disc text-sm text-red-700">
                @foreach ($errors->kosongkan->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('portal.settings.clear-data.store') }}" class="mt-4 space-y-4">
            @csrf
            <fieldset class="grid gap-2 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-semibold">Kategori yang akan dikosongkan</legend>
                @foreach ($categories as $key => $label)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="kategori[]" value="{{ $key }}" @checked(in_array($key, (array) old('kategori', []), true))> {{ $label }}
                    </label>
                @endforeach
            </fieldset>
            <label class="flex items-start gap-2 text-sm text-red-800">
                <input type="checkbox" name="hapus_riwayat" value="1" @checked(old('hapus_riwayat'))>
                Hapus juga pendaftaran ujian, jawaban, dan nilai siswa jika Data Siswa dipilih.
            </label>
            <label class="block text-sm font-semibold">Ketik KOSONGKAN untuk konfirmasi
                <input name="konfirmasi" required autocomplete="off" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="block text-sm font-semibold">Kata sandi Admin saat ini
                <input name="konfirmasi_password" type="password" required autocomplete="current-password" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">
            </label>
            <div class="flex justify-end border-t border-slate-200 pt-4">
                <button type="submit" class="w-full cursor-pointer rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700 sm:w-auto">Proses Pengosongan Data</button>
            </div>
        </form>
    </section>
@endsection
