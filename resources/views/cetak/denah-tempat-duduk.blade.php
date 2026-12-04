@extends('layouts.portal-print')

@section('title', 'Cetak Denah Tempat Duduk')

@push('head')
    <style>
        .screen-wrap .seating-chart { padding: 16px; }
        .seating-heading { margin-bottom: 2mm; padding-bottom: 2mm; border-bottom: 1px solid #111827; text-align: center; line-height: 1.15; font-weight: bold; }
        .seating-heading h2, .seating-heading p { font-size: 14px; }
        .seating-room { margin-bottom: 2mm; text-align: center; font-weight: bold; }
        .seating-front { width: 28mm; padding: 1mm; border: 1px solid #374151; margin: 0 auto 2mm; text-align: center; font-weight: bold; }
        .screen-wrap .seating-grid { width: 100%; table-layout: fixed; }
        .screen-wrap .seating-grid td { height: 26mm; padding: 1.25mm 2mm; border: 0; text-align: center; vertical-align: middle; overflow-wrap: anywhere; }
        .seat-card { width: 24mm; max-width: 100%; margin: 0 auto; border: .5px solid #64748b; }
        .seat-photo { display: grid; place-items: center; width: 100%; height: 33mm; margin: 0 auto; overflow: hidden; color: #475569; }
        .seat-photo img { width: 100%; height: 100%; object-fit: contain; }
        .seat-photo .fa-user { font-size: 20mm; line-height: 1; }
        .seat-number { display: block; padding: .3mm .5mm; border-top: .5px solid #64748b; font-size: 10px; }
        @media print {
            @page seating-a4 { size: A4 portrait; margin: 10mm; }
            body { page: seating-a4; }
            .screen-wrap .seating-chart { padding: 0; }
            .screen-wrap .seating-grid td { padding: .75mm 1.5mm; }
            .seat-number { line-height: 1.05; }
            .seating-heading { margin-bottom: 1mm; padding-bottom: 1mm; }
            .seating-room { margin-bottom: 1mm; }
            .seating-front { padding: .5mm; margin-bottom: 1mm; }
        }
    </style>
@endpush

@section('print-content')
    <form method="GET" action="{{ route('portal.print.seating-chart') }}" class="toolbar no-print">
        <input type="hidden" name="tampilkan" value="1">
        <h1>Cetak Denah Tempat Duduk</h1>
        <label>Ruang
            <select name="ruangan_id">
                <option value="">Semua ruang</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected($roomId === $room->id)>{{ $room->nama_ruang }}</option>
                @endforeach
            </select>
        </label>
        <label>Sesi
            <select name="sesi_id">
                <option value="">Semua sesi</option>
                @foreach ($sessions as $session)
                    <option value="{{ $session->id }}" @selected($sessionId === $session->id)>{{ $session->nama_sesi }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="button">Tampilkan Denah</button>
        @if ($charts->isNotEmpty() && $charts->every(fn ($chart) => $chart['overflow']->isEmpty()))
            <button type="button" class="button" onclick="printDocument()">Cetak Denah</button>
        @endif
    </form>

    @if (! $applied)
        <div class="empty-state no-print">Klik Tampilkan Denah untuk melihat posisi kursi.</div>
    @elseif ($charts->isEmpty())
        <div class="empty-state no-print">Tidak ada peserta aktif yang memiliki ruang dan sesi sesuai filter.</div>
    @endif

    @foreach ($charts as $chart)
        @if ($chart['overflow']->isNotEmpty())
            <div role="alert" class="empty-state no-print">
                {{ $chart['room'] }} &middot; {{ $chart['session'] }} memiliki {{ $chart['capacity'] }} kursi untuk {{ $chart['participants'] }} peserta.
                Peserta tanpa kursi: {{ $chart['overflow']->map(fn ($student) => $student->no_peserta ?: $student->nama)->implode(', ') }}.
                Sesuaikan pembagian ruang sebelum mencetak.
            </div>
        @endif
        <section class="paper seating-chart print-page-break">
            <header class="seating-heading">
                <h2>DENAH TEMPAT DUDUK PESERTA {{ mb_strtoupper($activeExamType?->nama ?: 'UJIAN SEKOLAH') }}</h2>
                <p>{{ mb_strtoupper($identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU') }}</p>
                <p>TAHUN PELAJARAN {{ $identity?->tahun_ajaran ?: '-' }}</p>
                <p>{{ mb_strtoupper($chart['session']) }}</p>
            </header>
            <p class="seating-room">{{ $chart['room'] }}</p>
            <p class="seating-front">PENGAWAS</p>
            <table class="seating-grid" aria-label="Denah {{ $chart['room'] }}, {{ $chart['session'] }}">
                <tbody>
                    @foreach ($chart['rows'] as $row)
                        <tr>
                            @foreach ($row as $student)
                                <td>
                                    @if ($student)
                                        <div class="seat-card">
                                            <div class="seat-photo">
                                                @if ($student->foto_path)
                                                    <img src="{{ asset('storage/'.$student->foto_path) }}" alt="Foto {{ $student->nama }}">
                                                @else
                                                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                                                @endif
                                            </div>
                                            <strong class="seat-number">{{ $student->no_peserta ?: 'Belum ada nomor' }}</strong>
                                        </div>
                                    @else
                                        <span aria-label="Kursi kosong">&ndash;</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endforeach
@endsection
