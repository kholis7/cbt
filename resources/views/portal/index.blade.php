@extends('layouts.portal')

@section('title', 'Dashboard')

@section('content')
    @php
        $cards = [
            ['label' => 'DATA SISWA', 'value' => number_format($jumlahSiswa), 'description' => 'Peserta terdaftar', 'icon' => 'fa-users', 'color' => 'text-emerald-600', 'surface' => 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-white'],
            ['label' => 'DATA BANK SOAL', 'value' => $jumlahBankSoal === null ? '—' : number_format($jumlahBankSoal), 'description' => $jumlahBankSoal === null ? 'Modul bank soal belum tersedia' : 'Bank soal terdaftar', 'icon' => 'fa-database', 'color' => 'text-blue-600', 'surface' => 'border-blue-200 bg-gradient-to-br from-blue-50 to-white'],
            ['label' => 'BANK SOAL BELUM VALID', 'value' => $jumlahBankSoalBelumValid === null ? '—' : number_format($jumlahBankSoalBelumValid), 'description' => $jumlahBankSoalBelumValid === null ? 'Modul bank soal belum tersedia' : 'Bank soal yang perlu diperiksa', 'icon' => 'fa-triangle-exclamation', 'color' => 'text-amber-600', 'surface' => 'border-amber-200 bg-gradient-to-br from-amber-50 to-white'],
            ['label' => 'MATA PELAJARAN', 'value' => number_format($jumlahMataPelajaran), 'description' => 'Mata pelajaran terdaftar', 'icon' => 'fa-book', 'color' => 'text-violet-700', 'surface' => 'border-violet-200 bg-gradient-to-br from-violet-50 to-white'],
        ];
    @endphp

    <div class="space-y-6">
        <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($cards as $card)
                <article class="relative isolate overflow-hidden rounded-xl border p-4 shadow-sm {{ $card['surface'] }}">
                    <span aria-hidden="true" class="fa-solid {{ $card['icon'] }} pointer-events-none absolute -right-2 top-1/2 -translate-y-1/2 select-none text-7xl leading-none {{ $card['color'] }} opacity-10 sm:text-8xl"></span>
                    <div class="relative z-10 max-w-[78%] sm:max-w-[72%]">
                        <p class="mb-2 min-h-8 text-xs font-semibold text-slate-500">{{ $card['label'] }}</p>
                        <p class="text-2xl font-extrabold text-slate-900">{{ $card['value'] }}</p>
                        <p class="mt-1 text-[11px] text-slate-500">{{ $card['description'] }}</p>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            <article class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-7">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="flex items-center gap-2">
                        <span aria-hidden="true" class="text-amber-500">◉</span>
                        <h2 class="text-base font-bold">Pengumuman Ujian</h2>
                    </div>
                    <a href="{{ route('portal.announcements.create') }}" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">
                        <span aria-hidden="true">+</span> Buat Pengumuman
                    </a>
                </div>
                <div class="max-h-96 flex-1 space-y-3 overflow-y-auto p-4">
                    @forelse ($pengumuman as $item)
                        <div class="space-y-1.5 rounded-xl border p-3.5 {{ $item->prioritas === 'Penting' ? 'border-amber-200 bg-amber-50/50' : 'border-slate-200 bg-slate-50/60' }}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-start gap-2">
                                    <span class="mt-0.5 shrink-0 rounded px-2 py-0.5 text-[10px] font-bold uppercase {{ $item->prioritas === 'Penting' ? 'bg-amber-500 text-slate-950' : 'bg-blue-100 text-blue-700' }}">{{ $item->prioritas }}</span>
                                    <h3 class="text-sm font-bold text-slate-900">{{ $item->judul }}</h3>
                                </div>
                                <form action="{{ route('portal.announcements.destroy', $item) }}" method="POST" onsubmit="return confirm('Hapus pengumuman ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Hapus pengumuman {{ $item->judul }}">×</button>
                                </form>
                            </div>
                            <p class="whitespace-pre-line text-xs leading-relaxed text-slate-600">{{ $item->isi }}</p>
                            <p class="text-[11px] text-slate-400">{{ $item->penulis->nama }} · {{ $item->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-slate-400">Belum ada pengumuman.</div>
                    @endforelse
                </div>
                <a href="{{ route('portal.announcements.index') }}" class="border-t border-slate-200 px-5 py-3 text-center text-xs font-semibold text-blue-700 hover:bg-slate-50">
                    Lihat semua pengumuman
                </a>
            </article>

            <article class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-5">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div class="flex items-center gap-2">
                        <span aria-hidden="true" class="text-blue-600">◷</span>
                        <h2 class="text-base font-bold">Log Aktivitas</h2>
                    </div>
                    @if ($logAktivitas->isNotEmpty())
                        <form method="POST" action="{{ route('portal.logs.clear') }}" onsubmit="return confirm('Hapus seluruh riwayat Log Aktivitas secara permanen?');">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="konfirmasi" value="1">
                            <button type="submit" title="Hapus semua log" aria-label="Hapus semua log" class="rounded-lg px-3 py-2 text-red-700 hover:bg-red-50 focus-visible:ring-2">
                                <i class="fa-solid fa-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    @endif
                </div>
                @if (session('status_log'))
                    <p role="status" class="px-5 py-2 text-sm text-emerald-700">{{ session('status_log') }}</p>
                @endif
                <div class="flex-1 divide-y divide-slate-100">
                    @forelse ($logAktivitas as $log)
                        @php
                            $logStyles = [
                                'info' => 'bg-blue-100 text-blue-700',
                                'success' => 'bg-emerald-100 text-emerald-700',
                                'warning' => 'bg-amber-100 text-amber-700',
                                'danger' => 'bg-red-100 text-red-700',
                            ];
                        @endphp
                        <div class="flex gap-3 px-5 py-3.5">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $logStyles[$log->tipe] }}">{{ strtoupper(substr($log->tipe, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="text-xs leading-relaxed text-slate-700"><span class="font-bold">{{ $log->aktor }}</span> {{ $log->aksi }}</p>
                                <p class="mt-1 text-[10px] text-slate-400">{{ $log->created_at->diffForHumans() }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="px-5 py-10 text-center text-sm text-slate-400">Belum ada aktivitas tercatat.</div>
                    @endforelse
                </div>
            </article>
        </section>
    </div>
@endsection
