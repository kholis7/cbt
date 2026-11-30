@extends('layouts.portal')

@section('title', 'Peringkat Ujian')

@section('content')
    <section class="mb-6 rounded-2xl bg-slate-900 p-5 text-white shadow-sm sm:p-6">
        <h1 class="text-xl font-extrabold">Peringkat Ujian</h1>
        <p class="mt-1 text-sm text-slate-300">
            {{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }} · {{ $attempt->jadwal->jenisUjian->nama }}
            @if ($attempt->siswa->kelas)
                · {{ $attempt->siswa->kelas->nama }}
            @endif
        </p>
    </section>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[600px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Peringkat</th>
                        <th class="px-4 py-3">Nama Siswa</th>
                        <th class="px-4 py-3">Kelas</th>
                        <th class="px-4 py-3">Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rankings as $rankedAttempt)
                        @php
                            $ownResult = $rankedAttempt->siswa_id === $attempt->siswa_id;
                            $hasScore = $rankedAttempt->status === 'Selesai' && $rankedAttempt->nilai_akhir !== null;
                        @endphp
                        <tr @class(['bg-blue-50 font-semibold' => $ownResult])>
                            <td class="px-4 py-3 font-mono text-slate-600">{{ $hasScore ? $loop->iteration : '—' }}</td>
                            <td class="px-4 py-3 text-slate-900">
                                {{ $rankedAttempt->siswa->nama }}
                                @if ($ownResult)
                                    <span class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-800">Anda</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $rankedAttempt->siswa->kelas->nama }}</td>
                            <td class="px-4 py-3 text-slate-900">
                                @if ($hasScore)
                                    {{ number_format((float) $rankedAttempt->nilai_akhir, 2) }}
                                @elseif ($rankedAttempt->status === 'Selesai')
                                    <span class="text-amber-700">Menunggu penilaian</span>
                                @else
                                    <span class="text-slate-500">Belum selesai</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-10 text-center text-sm text-slate-500">
                                @if ($attempt->siswa->kelas_id === null)
                                    Kelas Anda belum ditetapkan, sehingga peringkat kelas belum tersedia.
                                @else
                                    Belum ada peserta sekelas yang mengikuti ujian mata pelajaran ini.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <a href="{{ route('portal.student-results.index') }}" class="mt-5 inline-flex rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kembali ke Hasil Ujian</a>
@endsection
