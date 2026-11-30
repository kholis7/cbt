@extends('layouts.print')

@section('title', 'Cetak Berita Acara')

@section('content')
    @include('cetak._filter-jadwal', ['filterAction' => route('portal.print.minutes'), 'filterTitle' => 'Cetak Berita Acara'])

    @if (! $schedule)
        <div class="empty-state no-print">Pilih jadwal ujian untuk menyiapkan berita acara.</div>
    @else
        @php
            $participants = $schedule->peserta;
            $startedCount = $participants->filter(fn ($participant) => $participant->mulai_pada !== null)->count();
            $finishedCount = $participants->filter(fn ($participant) => $participant->selesai_pada !== null)->count();
            $lockedCount = $participants->where('status', 'Terkunci')->count();
            $violationCount = $participants->sum('jumlah_pelanggaran');
        @endphp
        <button type="button" class="button no-print" onclick="printDocument()">Cetak Berita Acara</button>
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
                    <h2>Berita Acara Pelaksanaan Ujian</h2>
                    <p>{{ $identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU' }}</p>
                    <p>Tahun Ajaran {{ $identity?->tahun_ajaran ?: '-' }} · Semester {{ $identity?->semester ?: '-' }}</p>
                </div>
            </header>

            <p style="margin-top:18px;line-height:1.7;text-align:justify">
                Pada hari {{ $schedule->waktu_mulai->translatedFormat('l') }}, tanggal {{ $schedule->waktu_mulai->translatedFormat('d F Y') }},
                telah dilaksanakan ujian berbasis komputer dengan keterangan sebagai berikut:
            </p>
            <div class="metadata">
                <div><strong>Jenis Ujian</strong><span>{{ $schedule->jenisUjian->nama }}</span></div>
                <div><strong>Mata Pelajaran</strong><span>{{ $schedule->bankSoal->mataPelajaran->nama_mapel }}</span></div>
                <div><strong>Waktu</strong><span>{{ $schedule->waktu_mulai->format('H:i') }}–{{ $schedule->waktu_selesai->format('H:i') }}</span></div>
                <div><strong>Durasi</strong><span>{{ $schedule->lama_menit }} menit</span></div>
                <div><strong>Sesi</strong><span>{{ $schedule->sesi->nama_sesi }}</span></div>
                <div><strong>Pengawas Ruang</strong><span>{{ $schedule->pengawas?->nama ?: '-' }}</span></div>
                <div><strong>Kelas</strong><span>{{ $filters['kelas_id'] ? ($classes->firstWhere('id', $filters['kelas_id'])?->nama ?? '-') : 'Semua Kelas' }}</span></div>
                <div><strong>Ruang</strong><span>{{ $filters['ruangan_id'] ? ($rooms->firstWhere('id', $filters['ruangan_id'])?->nama_ruang ?? '-') : 'Semua Ruang' }}</span></div>
            </div>

            <h3>Rekap Pelaksanaan</h3>
            <table>
                <tbody>
                    <tr><th>Jumlah peserta terdaftar</th><td>{{ $participants->count() }}</td><th>Peserta memulai sesi</th><td>{{ $startedCount }}</td></tr>
                    <tr><th>Peserta menyelesaikan ujian</th><td>{{ $finishedCount }}</td><th>Peserta belum memulai</th><td>{{ $participants->count() - $startedCount }}</td></tr>
                    <tr><th>Sesi terkunci</th><td>{{ $lockedCount }}</td><th>Jumlah pelanggaran fokus</th><td>{{ $violationCount }}</td></tr>
                </tbody>
            </table>

            <h3 style="margin-top:18px">Catatan / Kejadian Selama Ujian</h3>
            <div style="height:150px;border:1px solid #374151;padding:10px"></div>
            <p style="margin-top:12px">Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

            <div class="signatures" style="margin-top:22px">
                <div>Pengawas Ruang<div class="signature-space"></div><strong>{{ $schedule->pengawas?->nama ?: '........................................' }}</strong></div>
                <div>Proktor<div class="signature-space"></div><strong>{{ $identity?->nama_proktor ?: auth()->user()->nama }}</strong></div>
            </div>
            <div style="margin-top:15px;text-align:right">
                {{ $identity?->kota ?: 'Indramayu' }}, {{ now()->translatedFormat('d F Y') }}<br>
                Kepala Sekolah
                <div class="signature-space"></div>
                @if ($identity?->ttd_kepsek_path)
                    <img class="signature-image" src="{{ asset('storage/'.$identity->ttd_kepsek_path) }}" alt="Tanda tangan kepala sekolah" style="height:44px">
                @endif
                <strong style="display:block">{{ $identity?->nama_kepsek ?: '........................................' }}</strong>
                <span>NIP. {{ $identity?->nip_kepsek ?: '-' }}</span>
            </div>
        </section>
    @endif
@endsection
