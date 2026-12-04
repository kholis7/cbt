@extends('layouts.portal')

@section('title', 'Rekap Nilai')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900">Rekap Nilai</h1>
            <p class="mt-1 text-sm text-slate-500">Nilai ujian selesai, lembar jawaban, koreksi esai, dan ujian ulang.</p>
        </div>
        <a href="{{ route('portal.reports.export.xlsx', request()->query()) }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Unduh Excel (.xlsx)</a>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <div>
            <label for="filter-mapel" class="mb-1 block text-xs font-semibold text-slate-600">Mata Pelajaran</label>
            <select id="filter-mapel" name="mapel_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua mata pelajaran</option>
                @foreach ($subjects as $subject)
                    <option value="{{ $subject->id }}" @selected((string) $filters['mapel_id'] === (string) $subject->id)>{{ $subject->nama_mapel }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-kelas" class="mb-1 block text-xs font-semibold text-slate-600">Kelas</label>
            <select id="filter-kelas" name="kelas_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua kelas</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->id }}" @selected((string) $filters['kelas_id'] === (string) $class->id)>{{ $class->nama }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="per-halaman" class="mb-1 block text-xs font-semibold text-slate-600">Baris per halaman</label>
            <select id="per-halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([10, 25, 50, 100] as $count)
                    <option value="{{ $count }}" @selected($filters['per_halaman'] === $count)>{{ $count }}</option>
                @endforeach
            </select>
        </div>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
    </form>

    @if ($attempts === null)
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
            Klik Terapkan untuk menampilkan rekap nilai.
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-287.5 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Peserta</th>
                            <th class="px-4 py-3">Kelas &amp; Mata Pelajaran</th>
                            <th class="px-4 py-3 text-center">Jawaban ✓ / ✕</th>
                            <th class="px-4 py-3 text-right">Nilai Non-Esai</th>
                            <th class="px-4 py-3 text-right">Nilai Esai</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($attempts as $attempt)
                            @php
                                $essayCount = $attempt->jawaban->filter(fn ($answer) => $answer->butirSoal?->tipe_soal === 'ESAI')->count();
                                $canRetry = $attempt->jadwal->ulang_kkm
                                    && $attempt->nilai_akhir !== null
                                    && (float) $attempt->nilai_akhir < (float) $attempt->jadwal->kkm;
                            @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ $attempt->siswa->nama }}</div>
                                    <div class="mt-0.5 font-mono text-xs text-slate-500">{{ $attempt->siswa->no_peserta ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ $attempt->siswa->kelas?->nama ?? '-' }}</div>
                                    <div class="mt-0.5 text-xs text-slate-500">{{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }} · {{ $attempt->jadwal->jenisUjian->nama }}</div>
                                </td>
                                <td class="px-4 py-3 text-center text-xs font-bold">
                                    <span class="text-emerald-700">{{ $attempt->correct_count }} ✓</span>
                                    <span class="mx-1 text-slate-300">/</span>
                                    <span class="text-red-700">{{ $attempt->wrong_count }} ✕</span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ $attempt->nilai_otomatis === null ? 'Belum dinilai' : number_format((float) $attempt->nilai_otomatis, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono">
                                    @if ($essayCount === 0)
                                        -
                                    @elseif ($attempt->pending_essay_count > 0)
                                        <span class="text-amber-700">Menunggu koreksi</span>
                                    @else
                                        {{ number_format((float) $attempt->nilai_esai, 2) }}
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-blue-700">{{ $attempt->nilai_akhir === null ? '-' : number_format((float) $attempt->nilai_akhir, 2) }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('portal.reports.answers.show', ['ujianPeserta' => $attempt->id] + $filters) }}" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">Lihat</a>
                                        @if ($essayCount > 0)
                                            <a href="{{ route('portal.reports.essays.show', ['ujianPeserta' => $attempt->id] + $filters) }}" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Esai</a>
                                        @endif
                                        @if ($canRetry)
                                            <form action="{{ route('portal.reports.retry', ['ujianPeserta' => $attempt->id] + $filters) }}" method="POST" onsubmit="return confirm('Reset jawaban dan nilai peserta untuk mengizinkan ujian ulang?')">
                                                @csrf
                                                <button class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100">Ulang</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">Belum ada hasil ujian yang sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($attempts->hasPages())
                <div class="border-t border-slate-100 p-4">{{ $attempts->links() }}</div>
            @endif
        </div>
    @endif
@endsection
