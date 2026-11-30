@extends('layouts.portal')

@section('title', 'Hasil Ujian')

@section('content')
    <section class="mb-6 rounded-2xl bg-slate-900 p-5 text-white shadow-sm sm:p-6">
        <h1 class="text-xl font-extrabold">Hasil Ujian</h1>
        <p class="mt-1 text-sm text-slate-300">Nilai dan peringkat untuk ujian yang sudah selesai.</p>
    </section>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">No</th>
                        <th class="px-4 py-3">Mata Pelajaran</th>
                        <th class="px-4 py-3">Ujian</th>
                        <th class="px-4 py-3">Hasil/Nilai</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3">Peringkat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($attempts as $attempt)
                        <tr>
                            <td class="px-4 py-3 font-mono text-slate-500">{{ $attempts->firstItem() + $loop->index }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $attempt->jadwal->jenisUjian->nama }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-800">
                                @if (! $attempt->jadwal->tampil_hasil)
                                    -
                                @elseif ($attempt->nilai_akhir === null)
                                    <span class="font-medium text-amber-700">Menunggu koreksi esai</span>
                                @else
                                    {{ number_format((float) $attempt->nilai_akhir, 2) }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ $attempt->jadwal->tampil_hasil ? '-' : 'Nilai Tidak Ditampilkan' }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($attempt->jadwal->tampil_hasil && $attempt->nilai_akhir !== null)
                                    <a href="{{ route('portal.student-results.ranking', $attempt) }}" aria-label="Lihat peringkat {{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }}" title="Lihat peringkat" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 font-bold text-blue-700 hover:bg-blue-100">
                                        ↗
                                    </a>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">Belum ada ujian yang selesai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($attempts->hasPages())
            <div class="border-t border-slate-100 p-4">{{ $attempts->links() }}</div>
        @endif
    </div>
@endsection
