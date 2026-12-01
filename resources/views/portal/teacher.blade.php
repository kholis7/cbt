@extends('layouts.portal')

@section('title', 'Beranda Guru')

@section('content')
    <h1 class="mb-5 text-xl font-extrabold text-slate-900">Beranda Guru</h1>

    @php
        $cards = [
            ['label' => 'Bank Soal', 'value' => $jumlahBankSoal, 'route' => 'portal.question-banks.index', 'icon' => 'fa-folder-open', 'color' => 'text-blue-600', 'surface' => 'border-blue-200 bg-gradient-to-br from-blue-50 to-white'],
            ['label' => 'Bank Soal Valid', 'value' => $jumlahBankSoalValid, 'route' => 'portal.question-banks.index', 'icon' => 'fa-circle-check', 'color' => 'text-emerald-600', 'surface' => 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-white'],
            ['label' => 'Koreksi Jawaban', 'value' => $jumlahPerluKoreksi, 'route' => 'portal.teacher-grading.essays.index', 'icon' => 'fa-pen-to-square', 'color' => 'text-amber-600', 'surface' => 'border-amber-200 bg-gradient-to-br from-amber-50 to-white'],
            ['label' => 'Lihat Nilai', 'value' => $jumlahNilai, 'route' => 'portal.teacher-grading.grades.index', 'icon' => 'fa-chart-column', 'color' => 'text-violet-700', 'surface' => 'border-violet-200 bg-gradient-to-br from-violet-50 to-white'],
        ];
    @endphp

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($cards as $card)
            <a href="{{ route($card['route']) }}" class="relative isolate block overflow-hidden rounded-xl border p-4 shadow-sm hover:border-blue-300 {{ $card['surface'] }}">
                <span aria-hidden="true" class="fa-solid {{ $card['icon'] }} pointer-events-none absolute -right-2 top-1/2 -translate-y-1/2 select-none text-7xl leading-none {{ $card['color'] }} opacity-10 sm:text-8xl"></span>
                <div class="relative z-10 max-w-[78%] sm:max-w-[72%]">
                    <h2 class="mb-2 min-h-8 text-xs font-semibold text-slate-700">{{ $card['label'] }}</h2>
                    <p class="text-2xl font-extrabold text-slate-900">{{ number_format($card['value']) }}</p>
                </div>
            </a>
        @endforeach
    </div>

    <section class="mt-6 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="teacher-announcements">
        <h2 id="teacher-announcements" class="text-lg font-bold text-slate-900">Pengumuman</h2>
        <div class="mt-3 space-y-3">
            @forelse ($pengumuman as $item)
                <article class="rounded-lg border border-slate-200 p-3 {{ $item->prioritas === 'Penting' ? 'bg-amber-50' : 'bg-slate-50' }}">
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h3 class="text-sm font-bold text-slate-900">{{ $item->judul }}</h3>
                        <time class="text-xs text-slate-500" datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->format('d/m/Y H:i') }}</time>
                    </div>
                    <p class="mt-2 whitespace-pre-line break-words text-sm text-slate-700">{{ $item->isi }}</p>
                </article>
            @empty
                <p class="text-sm text-slate-500">Belum ada pengumuman.</p>
            @endforelse
        </div>
    </section>
@endsection
