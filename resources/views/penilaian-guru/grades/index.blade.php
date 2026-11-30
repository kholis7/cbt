@extends('layouts.portal')

@section('title', 'Lihat Nilai')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900">Lihat Nilai</h1>
            <p class="mt-1 text-sm text-slate-500">Nilai peserta pada ujian dari bank soal yang Anda kelola.</p>
            <p class="mt-1 text-xs text-slate-500">Poin per tipe dinormalisasi terhadap total bobot poin lalu dikalikan bobot persentase tipe pada bank. Nilai akhir tersedia setelah seluruh esai dikoreksi.</p>
        </div>
        <a href="{{ route('portal.teacher-grading.grades.export', request()->query()) }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Unduh Excel (.xlsx)</a>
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

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1050px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Peserta</th>
                        <th class="px-4 py-3">Kelas & Mata Pelajaran</th>
                        <th class="px-4 py-3 text-center">Jawaban ✓ / ✕</th>
                        <th class="px-4 py-3 text-right">Nilai Non-Esai</th>
                        <th class="px-4 py-3 text-right">Nilai Esai</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Lembar Jawaban</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($attempts as $attempt)
                        @php
                            $essayCount = $attempt->jawaban->filter(fn ($answer) => $answer->butirSoal?->tipe_soal === 'ESAI')->count();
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
                                    <span aria-label="Tidak ada soal esai"></span>
                                @elseif ($attempt->pending_essay_count > 0)
                                    <span class="text-amber-700">Menunggu koreksi</span>
                                @else
                                    {{ number_format((float) $attempt->nilai_esai, 2) }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-blue-700">{{ $attempt->nilai_akhir === null ? '-' : number_format((float) $attempt->nilai_akhir, 2) }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('portal.teacher-grading.grades.show', $attempt) }}" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">Lihat</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">Belum ada nilai ujian untuk bank soal Anda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $attempts->links() }}</div>
@endsection
