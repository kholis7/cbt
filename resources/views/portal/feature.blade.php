@extends('layouts.portal')

@section('title', $featureTitle)

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <span class="inline-flex rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Dalam tahap pengerjaan</span>
        <h2 class="mt-4 text-2xl font-bold">{{ $featureTitle }}</h2>
        <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
            Halaman ini sudah terdaftar pada navigasi sesuai peran, tetapi fitur dan alur kerjanya belum diimplementasikan.
            Modul akan dibangun bertahap mengikuti PRD dan prototipe sekolah.
        </p>
        <a href="{{ route('portal.home') }}" class="mt-6 inline-flex rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
            Kembali ke portal
        </a>
    </section>
@endsection
