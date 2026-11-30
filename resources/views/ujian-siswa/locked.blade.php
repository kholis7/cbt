@extends('layouts.portal')

@section('title', 'Sesi Ujian Terkunci')

@section('content')
    <section class="mx-auto max-w-xl rounded-2xl border border-red-200 bg-white p-7 text-center shadow-sm sm:p-9">
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-2xl font-black text-red-700">!</div>
        <h1 class="mt-5 text-2xl font-extrabold text-slate-900">Sesi Ujian Terkunci</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">
            Halaman ujian kehilangan fokus melebihi batas yang ditentukan. Jawaban yang sudah tersimpan tetap aman.
            Hubungi Pengawas Ruang untuk membuka kunci sesi.
        </p>
        <p class="mt-4 text-xs text-slate-500">Jumlah pelanggaran fokus: <strong>{{ $attempt->jumlah_pelanggaran }}</strong></p>
        <a href="{{ route('portal.student-exams.index') }}" class="mt-6 inline-flex rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Kembali ke Ruang Ujian</a>
    </section>
@endsection
