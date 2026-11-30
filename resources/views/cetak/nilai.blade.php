@extends('layouts.print')

@section('title', 'Cetak Nilai Ujian')

@section('content')
    @include('cetak._filter-jadwal', ['filterAction' => route('portal.print.grades'), 'filterTitle' => 'Cetak Nilai Ujian'])

    @if (! $schedule)
        <div class="empty-state no-print">Pilih jadwal ujian untuk menyiapkan daftar nilai.</div>
    @else
        <div class="no-print" style="margin-bottom:12px">
            <button type="button" class="button" onclick="printDocument()">Cetak Daftar Nilai</button>
            <a class="button secondary" href="{{ route('portal.print.grades.export', ['schedule' => $schedule->id] + request()->query()) }}">Unduh Excel (.xlsx)</a>
        </div>
        <section class="paper">
            <header class="document-header">
                <div class="school-logo">
                    @if ($identity?->logo_path)
                        <img src="{{ asset('storage/'.$identity->logo_path) }}" alt="Logo sekolah">
                    @else
                        <strong>YP</strong>
                    @endif
                </div>
                <div class="document-header-title">
                    <h2>Daftar Nilai Peserta Ujian</h2>
                    <p>{{ $identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU' }}</p>
                    <p>{{ $schedule->jenisUjian->nama }} · {{ $schedule->bankSoal->mataPelajaran->nama_mapel }} · {{ $schedule->waktu_mulai->format('d/m/Y') }}</p>
                </div>
            </header>
            <div class="metadata">
                <div><strong>Kelas / Filter</strong><span>{{ $filters['kelas_id'] ? ($classes->firstWhere('id', $filters['kelas_id'])?->nama ?? '-') : 'Semua Kelas' }}</span></div>
                <div><strong>Sesi</strong><span>{{ $schedule->sesi->nama_sesi }}</span></div>
                <div><strong>Ruang</strong><span>{{ $filters['ruangan_id'] ? ($rooms->firstWhere('id', $filters['ruangan_id'])?->nama_ruang ?? '-') : 'Semua Ruang' }}</span></div>
            </div>
            <table>
                <thead>
                    <tr><th>No</th><th>No. Peserta</th><th>Nama Siswa</th><th>Kelas</th><th>Benar</th><th>Salah</th><th>Non-Esai</th><th>Esai</th><th>Total</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($schedule->peserta as $participant)
                        @php
                            $hasEssay = $participant->jawaban->contains(fn ($answer) => $answer->butirSoal?->tipe_soal === 'ESAI');
                            $status = $participant->selesai_pada ? 'Selesai' : ($participant->mulai_pada ? $participant->status : 'Belum Ujian');
                        @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $participant->siswa->no_peserta ?? '-' }}</td>
                            <td>{{ $participant->siswa->nama }}</td>
                            <td>{{ $participant->siswa->kelas?->nama ?? '-' }}</td>
                            <td>{{ $participant->jawaban_benar_count }}</td>
                            <td>{{ $participant->jawaban_salah_count }}</td>
                            <td>{{ $participant->nilai_otomatis === null ? '-' : number_format((float) $participant->nilai_otomatis, 2) }}</td>
                            <td>{{ $hasEssay && $participant->nilai_esai !== null ? number_format((float) $participant->nilai_esai, 2) : '' }}</td>
                            <td>{{ $participant->nilai_akhir === null ? '-' : number_format((float) $participant->nilai_akhir, 2) }}</td>
                            <td>{{ $status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" style="text-align:center">Tidak ada peserta pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="signatures">
                <div>Guru Mata Pelajaran<div class="signature-space"></div><strong>{{ $schedule->bankSoal->guru?->nama ?: '........................................' }}</strong></div>
                <div>Kepala Sekolah<div class="signature-space"></div><strong>{{ $identity?->nama_kepsek ?: '........................................' }}</strong></div>
            </div>
        </section>
    @endif
@endsection
