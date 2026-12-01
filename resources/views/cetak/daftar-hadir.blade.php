@extends('layouts.portal-print')

@section('title', 'Cetak Daftar Hadir')

@push('head')
    <style>
        .screen-wrap .attendance-sheet .document-header-title h2,
        .screen-wrap .attendance-sheet .document-header-title p {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 16px;
            font-weight: 700;
            line-height: 1.15;
            margin: 0;
        }
        .screen-wrap .attendance-sheet .attendance-meta { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); align-items: start; gap: 12px; margin: 16px 0; }
        .screen-wrap .attendance-meta td { border: 0; padding: 2px 4px; }
        .screen-wrap .attendance-meta td:first-child { width: 1%; font-weight: bold; white-space: nowrap; }
        .screen-wrap .attendance-meta td > strong { white-space: nowrap; }
        .screen-wrap .attendance-meta td:nth-child(2) { width: 1em; }
        .screen-wrap .attendance-sheet .attendance-table th { text-transform: uppercase; }
        .screen-wrap .attendance-sheet .attendance-notes { margin: 14px 0; }
        .screen-wrap .attendance-sheet .attendance-close { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: start; }
        .screen-wrap .attendance-recap { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 4px 6px; align-items: start; border: 1px solid #111827; padding: 8px 12px; }
        .screen-wrap .attendance-recap strong { white-space: nowrap; }
        .screen-wrap .attendance-sheet .signatures { margin: 0; gap: 12px; }
        .screen-wrap .attendance-sheet .document-footer { grid-template-columns: 14% 1fr 14%; gap: 16px; align-items: stretch; }
        .screen-wrap .attendance-sheet .document-footer div { display: grid; min-height: 30px; place-items: center; text-transform: uppercase; font-weight: bold; }
        @media screen {
            .screen-wrap .attendance-sheet { padding: 24px; border: 1px solid #e2e8f0; border-radius: 1rem; }
        }
        @media print {
            .screen-wrap .attendance-sheet {
                display: flex;
                flex-direction: column;
                /* A4 is 297mm tall, with 10mm page margins and 1mm rounding allowance. */
                min-height: 276mm;
            }
            .screen-wrap .attendance-sheet .document-footer {
                margin-top: auto;
                padding-top: 14px;
            }
            .screen-wrap .attendance-notes, .screen-wrap .attendance-close, .screen-wrap .document-footer { break-inside: avoid; }
        }
    </style>
@endpush

@section('print-content')
    <section class="toolbar no-print">
        <h1>Cetak Daftar Hadir</h1>
        <p>Gunakan filter untuk memilih daftar hadir yang akan dicetak. Setiap jadwal dicetak pada lembar terpisah.</p>
        <form method="GET" action="{{ route('portal.print.attendance') }}" class="toolbar" style="width:100%;margin:0;padding:0;border:0">
            <input type="hidden" name="tampilkan" value="1">
            <label>Mata Pelajaran
                <select name="mapel_id">
                    <option value="">Semua mapel</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected($filters['mapel_id'] === $subject->id)>{{ $subject->nama_mapel }}</option>
                    @endforeach
                </select>
            </label>
            <label>Ruang
                <select name="ruangan_id">
                    <option value="">Semua ruang</option>
                    @foreach ($rooms as $room)
                        <option value="{{ $room->id }}" @selected($filters['ruangan_id'] === $room->id)>{{ $room->nama_ruang }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sesi
                <select name="sesi_id">
                    <option value="">Semua sesi</option>
                    @foreach ($sessions as $session)
                        <option value="{{ $session->id }}" @selected($filters['sesi_id'] === $session->id)>{{ $session->nama_sesi }}</option>
                    @endforeach
                </select>
            </label>
            <label>Kelas
                <select name="kelas_id">
                    <option value="">Semua kelas</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}" @selected($filters['kelas_id'] === $class->id)>{{ $class->nama }}</option>
                    @endforeach
                </select>
            </label>
            <label>Jadwal Ujian
                <select name="jadwal_id">
                    <option value="">Semua jadwal</option>
                    @foreach ($scheduleOptions as $option)
                        <option value="{{ $option->id }}" @selected($filters['jadwal_id'] === $option->id)>
                            {{ $option->bankSoal->mataPelajaran->nama_mapel }} · {{ $option->jenisUjian->nama }} · {{ $option->waktu_mulai->format('d/m/Y H:i') }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="button">Terapkan Filter</button>
            <a href="{{ route('portal.home') }}" class="button secondary">Kembali</a>
        </form>
        @if ($schedules->isNotEmpty())
            <button type="button" class="button" onclick="printDocument()">Cetak Semua Daftar Hadir</button>
        @endif
    </section>

    @if (! $applied)
        <div class="empty-state no-print">Klik Terapkan Filter untuk menampilkan daftar hadir.</div>
    @elseif ($schedules->isEmpty())
        <div class="empty-state no-print">Tidak ada jadwal ujian yang cocok dengan filter.</div>
    @endif

    @foreach ($schedules as $schedule)
        @php
            $participants = $schedule->peserta;
            $schoolName = $identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU';
            $roomNames = $participants->pluck('siswa.ruangan.nama_ruang')->filter()->unique();
            $roomName = $filters['ruangan_id']
                ? $rooms->firstWhere('id', $filters['ruangan_id'])?->nama_ruang
                : ($roomNames->count() === 1 ? $roomNames->first() : 'Semua Ruang');
        @endphp
        <section class="paper attendance-sheet print-page-break">
            <header class="document-header">
                <div class="school-logo">
                    @if ($identity?->logo_tut_wuri_path)
                        <img src="{{ asset('storage/'.$identity->logo_tut_wuri_path) }}" alt="Logo Tut Wuri / Dinas Pendidikan">
                    @else
                    <svg width="56" height="56" viewBox="0 0 64 64" fill="none" role="img" aria-label="Logo contoh Tut Wuri Handayani">
                        <circle cx="32" cy="32" r="28" fill="#EFF6FF" stroke="#1D4ED8" stroke-width="2"/>
                        <path d="M32 14l13 8v13c0 9-5.5 15-13 18-7.5-3-13-9-13-18V22l13-8z" fill="#1D4ED8"/>
                        <circle cx="32" cy="31" r="6" fill="#F59E0B"/>
                        <path d="M24 39h16" stroke="#FFF" stroke-width="2.5" stroke-linecap="round"/>
                    </svg>
                    @endif
                </div>
                <div class="document-header-title">
                    <h2>Daftar Hadir Peserta</h2>
                    <p><strong>UJIAN {{ mb_strtoupper($schedule->jenisUjian->nama) }}</strong></p>
                    <p><strong>TAHUN PELAJARAN {{ $identity?->tahun_ajaran ?: '-' }}</strong></p>
                </div>
                <div class="school-logo">
                    @if ($identity?->logo_path)
                        <img src="{{ asset('storage/'.$identity->logo_path) }}" alt="Logo sekolah">
                    @else
                        <svg viewBox="0 0 64 64" width="56" height="56" role="img" aria-label="Logo sekolah YP">
                            <circle cx="32" cy="32" r="28" fill="#EFF6FF"/>
                            <path d="M20 42V22l12-6 12 6v20l-12 6-12-6z" fill="#1E3A8A"/>
                            <text x="32" y="37" text-anchor="middle" fill="#FFF" font-size="14" font-weight="bold">YP</text>
                        </svg>
                    @endif
                </div>
            </header>

            <div class="attendance-meta">
                <table aria-label="Sekolah dan jadwal">
                    <tbody>
                        <tr><td>NAMA SEKOLAH</td><td>:</td><td><strong>{{ mb_strtoupper($schoolName) }}</strong></td></tr>
                        <tr><td>RUANG</td><td>:</td><td>{{ $roomName ?: '-' }}</td></tr>
                        <tr><td>HARI/TANGGAL</td><td>:</td><td>{{ $schedule->waktu_mulai->translatedFormat('l, d F Y') }}</td></tr>
                        <tr><td>MATA PELAJARAN</td><td>:</td><td><strong>{{ $schedule->bankSoal->mataPelajaran->nama_mapel }}</strong></td></tr>
                    </tbody>
                </table>
                <table aria-label="Server dan sesi">
                    <tbody>
                        <tr><td>ID SERVER</td><td>:</td><td>{{ $identity?->id_server ?: '-' }}</td></tr>
                        <tr><td>SESI</td><td>:</td><td>{{ $schedule->sesi->nama_sesi }}</td></tr>
                        <tr><td>PUKUL</td><td>:</td><td>{{ $schedule->waktu_mulai->format('H:i') }} - {{ $schedule->waktu_selesai->format('H:i') }} WIB</td></tr>
                    </tbody>
                </table>
            </div>

            <table class="attendance-table">
                <thead>
                    <tr><th style="width:36px;text-align:center">No</th><th>Username</th><th>No Peserta</th><th>Nama Peserta</th><th style="width:24%;text-align:center">Tanda Tangan</th><th style="width:12%;text-align:center">Ket</th></tr>
                </thead>
                <tbody>
                    @forelse ($participants as $participant)
                        <tr>
                            <td style="text-align:center">{{ $loop->iteration }}</td>
                            <td>{{ $participant->siswa->username }}</td>
                            <td>{{ $participant->siswa->no_peserta ?? '-' }}</td>
                            <td>{{ $participant->siswa->nama }}</td>
                            <td class="signature-cell {{ $loop->iteration % 2 === 1 ? 'left' : 'center' }}">{{ $loop->iteration }}.</td>
                            <td></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="text-align:center">Tidak ada peserta pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <div class="attendance-notes">
                <strong>Keterangan:</strong>
                <div>1. Dibuat rangkap 3 (tiga), masing-masing untuk sekolah, Cabang Dinas dan Provinsi.</div>
                <div>2. Pengawas ruang menyilang Nama Peserta yang tidak hadir.</div>
            </div>

            <div class="attendance-close">
                <div class="attendance-recap">
                    <span>Jumlah Peserta yang Seharusnya Hadir</span><span>:</span><strong>{{ $participants->count() }} orang</strong>
                    <span>Jumlah Peserta yang Tidak Hadir</span><span>:</span><strong>_____ orang</strong>
                    <span>Jumlah Peserta Hadir</span><span>:</span><strong>_____ orang</strong>
                </div>
                <div class="signatures">
                    <div><strong>Proktor,</strong><div class="signature-space"></div><strong>( {{ $identity?->nama_proktor ?: auth()->user()->nama }} )</strong></div>
                    <div><strong>Pengawas Ruang,</strong><div class="signature-space"></div><strong>( {{ $schedule->pengawas?->nama ?: '........................................' }} )</strong></div>
                </div>
            </div>
            <footer class="document-footer">
                <div></div>
                <div>{{ $schedule->jenisUjian->nama }} - {{ $schoolName }}</div>
                <div></div>
            </footer>
        </section>
    @endforeach
@endsection
