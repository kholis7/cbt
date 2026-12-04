@extends('layouts.portal')

@section('title', 'Status Peserta Ujian')

@section('content')
    @php
        $waktuSekarang = now();
        $statusWaktu = $waktuSekarang->lt($schedule->waktu_mulai)
            ? 'BELUM DIMULAI'
            : ($expired ? 'WAKTU HABIS' : 'WAKTU BERJALAN');
        $statusWaktuStyle = $statusWaktu === 'WAKTU BERJALAN'
            ? 'bg-emerald-100 text-emerald-800'
            : ($statusWaktu === 'WAKTU HABIS' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800');
    @endphp
    <div class="mb-5">
        <a href="{{ route('portal.schedules.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">← Kembali ke Jadwal &amp; Sesi</a>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Status Peserta</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $schedule->bankSoal->kode_bank }} — {{ $schedule->bankSoal->mataPelajaran->nama_mapel }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $schedule->jenisUjian->nama }} · {{ $schedule->sesi->nama_sesi }} · {{ $schedule->waktu_mulai->format('d/m/Y H:i') }}–{{ $schedule->waktu_selesai->format('d/m/Y H:i') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded-full px-3 py-1.5 text-xs font-extrabold {{ $statusWaktuStyle }}">{{ $statusWaktu }}</span>
                <a href="{{ route('portal.schedules.edit', $schedule) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit Jadwal</a>
            </div>
        </div>
    </div>

    @php
        $totalPeserta = $schedule->peserta()->count();
        $sedangUjian = $schedule->peserta()->whereNotNull('mulai_pada')->whereNull('selesai_pada')->count();
        $belumUjian = $schedule->peserta()->whereNull('mulai_pada')->count();
        $selesaiUjian = $schedule->peserta()->whereNotNull('selesai_pada')->count();
    @endphp

    <div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => 'Total Peserta', 'value' => $totalPeserta, 'style' => 'text-slate-900'],
            ['label' => 'Sedang Ujian', 'value' => $sedangUjian, 'style' => 'text-blue-700'],
            ['label' => 'Belum Ujian', 'value' => $belumUjian, 'style' => 'text-amber-700'],
            ['label' => 'Selesai', 'value' => $selesaiUjian, 'style' => 'text-emerald-700'],
        ] as $card)
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ $card['label'] }}</p>
                <p class="mt-1 text-2xl font-extrabold {{ $card['style'] }}">{{ $card['value'] }}</p>
            </div>
        @endforeach
    </div>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif
    @error('konfirmasi')
        <p role="alert" class="mb-4 text-sm text-red-700">{{ $message }}</p>
    @enderror
    <div class="mb-5 flex flex-wrap gap-2">
        <form method="POST" action="{{ route('portal.schedules.participants.finish', $schedule) }}" onsubmit="return confirm('Selesaikan semua peserta yang sudah mulai, termasuk sesi terkunci? Jawaban tersimpan akan dinilai dan pengerjaan tidak bisa dilanjutkan.')">
            @csrf
            <input type="hidden" name="konfirmasi" value="1">
            <button type="submit" class="rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white">Selesai Semua</button>
        </form>
        <a href="{{ route('portal.print.attendance', ['jadwal_id' => $schedule->id]) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cetak Absensi</a>
        <a href="{{ route('portal.print.minutes', ['jadwal_id' => $schedule->id]) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cetak Berita Acara</a>
        <a href="{{ route('portal.print.grades', ['jadwal_id' => $schedule->id]) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cetak Nilai</a>
        <a href="{{ route('portal.print.grades.export', ['schedule' => $schedule->id]) }}" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Cetak Nilai Excel</a>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
            <p class="text-sm font-semibold text-slate-700">{{ $expired ? 'Semua peserta pada jadwal ini' : 'Peserta yang sedang mengerjakan' }}</p>
            <form method="GET" action="{{ route('portal.schedules.participants', $schedule) }}" class="flex items-center gap-2 text-sm">
                <label for="per_halaman" class="text-xs text-slate-500">Tampilkan</label>
                <select id="per_halaman" name="per_halaman" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                    @foreach ([10, 20, 25, 100] as $jumlah)
                        <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }}</option>
                    @endforeach
                </select>
                <span class="text-xs text-slate-500">per halaman</span>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-212.5 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">No Peserta</th>
                        <th class="px-4 py-3">Nama Siswa</th>
                        <th class="px-4 py-3">Kelas</th>
                        <th class="px-4 py-3">Lama Pengerjaan</th>
                        <th class="px-4 py-3">Jawaban Benar / Salah</th>
                        <th class="px-4 py-3">Nilai</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($peserta as $index => $record)
                        @php
                            $statusLabel = $record->mulai_pada ? $record->status : 'Belum Ujian';
                            $durasi = $record->mulai_pada
                                ? max(0, (int) $record->mulai_pada->diffInMinutes($record->selesai_pada ?? $waktuSekarang))
                                : null;
                            $badgeStyle = match ($statusLabel) {
                                'Selesai' => 'bg-emerald-100 text-emerald-800',
                                'Terkunci' => 'bg-red-100 text-red-800',
                                'Mengerjakan' => 'bg-blue-100 text-blue-800',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-600">{{ $record->siswa->no_peserta ?? $record->siswa->username }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $record->siswa->nama }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $record->siswa->kelas?->nama ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $durasi === null ? '—' : $durasi.' menit' }}</td>
                            <td class="px-4 py-3 text-xs">
                                @if ($record->mulai_pada)
                                    <span class="font-bold text-emerald-700">{{ $record->jawaban_benar_count }} ✓</span>
                                    <span class="mx-1 text-slate-300">/</span>
                                    <span class="font-bold text-red-700">{{ $record->jawaban_salah_count }} ✕</span>
                                    <span class="text-slate-400">({{ $record->jawaban_count }} jawaban)</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-slate-800">{{ $record->nilai_akhir ?? $record->nilai_otomatis ?? '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $badgeStyle }}">{{ $statusLabel }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-12 text-center text-sm text-slate-500">{{ $expired ? 'Belum ada peserta pada jadwal ini.' : 'Tidak ada peserta yang sedang mengerjakan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $peserta->links() }}</div>
    </section>
@endsection
