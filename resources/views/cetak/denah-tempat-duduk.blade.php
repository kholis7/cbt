@extends('layouts.portal-print')

@section('title', 'Cetak Denah Tempat Duduk')

@push('head')
    <style>
        .screen-wrap .seating-chart { padding: 16px; }
        .seating-heading { margin-bottom: 12px; text-align: center; }
        .seating-heading h2 { font-size: 17px; font-weight: bold; }
        .seating-front { padding: 4px; border: 1px solid #374151; margin-bottom: 8px; text-align: center; font-weight: bold; }
        .screen-wrap .seating-grid { table-layout: fixed; }
        .screen-wrap .seating-grid th { width: 9mm; padding: 4px; text-align: center; vertical-align: middle; }
        .screen-wrap .seating-grid td { padding: 1.5mm; text-align: center; vertical-align: middle; overflow-wrap: anywhere; }
        .seat-photo { display: grid; place-items: center; width: 12mm; max-width: 100%; height: 15mm; margin: 0 auto 1mm; border: 1px solid #9ca3af; overflow: hidden; color: #475569; }
        .seat-photo img { width: 100%; height: 100%; object-fit: cover; }
        .seat-number { display: block; font-size: 10px; }
        @media print {
            @page seating-a4 { size: A4 landscape; margin: 8mm; }
            body { page: seating-a4; }
            .screen-wrap .seating-chart { padding: 0; }
            .seating-heading { margin-bottom: 3mm; }
            .seating-front { margin-bottom: 2mm; }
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
        @if ($charts->isNotEmpty())
            <button type="button" class="button" onclick="printDocument()">Cetak Denah</button>
        @endif
    </form>

    @if (! $applied)
        <div class="empty-state no-print">Klik Tampilkan Denah untuk melihat posisi kursi.</div>
    @elseif ($charts->isEmpty())
        <div class="empty-state no-print">Tidak ada peserta aktif yang memiliki ruang dan sesi sesuai filter.</div>
    @endif

    @foreach ($charts as $chart)
        @foreach (array_chunk($chart['rows'], 6) as $page => $rows)
            <section class="paper seating-chart print-page-break">
                <header class="seating-heading">
                    <h2>Denah Tempat Duduk</h2>
                    <p>{{ $chart['room'] }} &middot; {{ $chart['session'] }}</p>
                </header>
                <p class="seating-front">Depan Ruang</p>
                <table class="seating-grid" aria-label="Denah {{ $chart['room'] }}, {{ $chart['session'] }}">
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $page * 6 + $loop->iteration }}</th>
                                @foreach ($row as $student)
                                    <td>
                                        @if ($student)
                                            <div class="seat-photo">
                                                @if ($student->foto_path)
                                                    <img src="{{ asset('storage/'.$student->foto_path) }}" alt="Foto {{ $student->nama }}">
                                                @else
                                                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                                                @endif
                                            </div>
                                            <strong class="seat-number">{{ $student->no_peserta ?: 'Belum ada nomor' }}</strong>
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
    @endforeach
@endsection
