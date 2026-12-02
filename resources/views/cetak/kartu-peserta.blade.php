@extends('layouts.portal-print')

@section('title', $title)

@push('head')
    <style>
        .screen-wrap .participant-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr)); gap: 16px; }
        .screen-wrap .participant-sheet, .screen-wrap .participant-class { display: contents; }
        .screen-wrap .participant-class-title { grid-column: 1 / -1; font-size: 16px; font-weight: 700; }
        .screen-wrap .participant-cards .student-card { box-sizing: border-box; display: flex; flex-direction: column; gap: 12px; max-width: none; min-height: 0; margin: 0; padding: 16px; border: 1px solid #0f172a; border-radius: 12px; }
        .screen-wrap .participant-cards .card-header-text { min-width: 0; line-height: 1.15; text-align: center; overflow-wrap: anywhere; }
        .screen-wrap .participant-cards .card-header-text strong { display: block; font-weight: 700; }
        .screen-wrap .participant-cards .card-header .school-logo { flex-shrink: 0; }
        .screen-wrap .participant-cards .card-header-text h2 { margin: 0; font-weight: 800; }
        .screen-wrap .participant-cards .card-body { grid-template-columns: min(22%, 80px) minmax(0, 1fr); align-items: start; gap: 12px; padding-top: 0; }
        .screen-wrap .participant-cards .student-photo { width: 100%; height: auto; aspect-ratio: 3 / 4; border-radius: 6px; flex-direction: column; gap: 4px; color: #475569; }
        .screen-wrap .participant-cards .card-identity td { padding: 0; border: 0; line-height: 1.15; overflow-wrap: anywhere; }
        .screen-wrap .participant-cards .card-identity td:first-child { width: 1%; padding-right: 5px; color: #475569; white-space: nowrap; }
        .screen-wrap .participant-cards .card-identity td:nth-child(2) { width: 1em; }
        .screen-wrap .participant-cards .card-identity .participant-name { display: block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .screen-wrap .participant-cards .card-signature { min-width: 150px; margin-top: auto; padding-top: 4px; line-height: 1.3; }
        .screen-wrap .participant-cards .signature-image { height: 44px; width: auto; max-width: 130px; }
        .screen-wrap .participant-cards .card-signature-space { display: grid; height: 44px; place-items: center; color: #475569; }
        .screen-wrap .participant-cards .schedule-card { width: min(100%, 93mm); height: 70mm; padding: 3mm; gap: 1mm; border-radius: 0; font-family: Cambria, Georgia, serif; font-size: 10px; line-height: 1.1; }
        .screen-wrap .schedule-watermark { position: absolute; inset: 0; display: grid; place-items: center; margin: 0; padding: 3mm; color: #0f172a; opacity: .10; font-size: 16px; font-weight: bold; text-align: center; pointer-events: none; }
        .screen-wrap .schedule-card .schedule-tables { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: 1mm; }
        .screen-wrap .schedule-card .schedule-tables.split { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .screen-wrap .schedule-card table { table-layout: fixed; }
        .screen-wrap .schedule-card th, .screen-wrap .schedule-card td { padding: .17em .22em; border: .5px solid #94a3b8; overflow-wrap: anywhere; }
        .screen-wrap .schedule-card th:nth-child(1) { width: 23%; }
        .screen-wrap .schedule-card th:nth-child(3) { width: 29%; }
        .screen-wrap .schedule-card th { text-align: center; font-weight: bold; }
        .screen-wrap .schedule-card td { text-align: left; font-weight: normal; }
        @media print {
            @page participant-a4 { size: A4 portrait; margin: 10mm; }
            body { page: participant-a4; }
            .screen-wrap .participant-cards { display: block; }
            .screen-wrap .participant-class { display: block; break-after: page; }
            .screen-wrap .participant-class:last-child { break-after: auto; }
            .screen-wrap .participant-sheet {
                display: grid;
                grid-template-columns: repeat(2, 93mm);
                grid-auto-rows: 70mm;
                justify-content: center;
                gap: 12mm 4mm;
                break-inside: avoid;
                break-after: page;
            }
            .screen-wrap .schedule-cards .participant-sheet { direction: rtl; }
            .screen-wrap .schedule-cards .student-card { direction: ltr; }
            .screen-wrap .participant-sheet:last-child { break-after: auto; }
            .screen-wrap .participant-cards .participant-sheet .student-card {
                width: 93mm;
                height: 70mm;
                max-width: 93mm;
                margin: 0;
                padding: 3mm;
                gap: 2mm;
                break-after: auto;
                page-break-after: auto;
            }
            .screen-wrap .participant-sheet .card-header { gap: 2mm; padding-bottom: 1.5mm; }
            .screen-wrap .participant-sheet .card-header .school-logo { width: 10mm; height: 10mm; flex-shrink: 0; }
            .screen-wrap .participant-sheet .card-header-text h2 { font-size: 12px; }
            .screen-wrap .participant-sheet .card-body { grid-template-columns: 15mm minmax(0, 1fr); gap: 2mm; }
            .screen-wrap .participant-sheet .card-identity { table-layout: fixed; }
            .screen-wrap .participant-sheet .card-identity td:first-child { width: 7.5em; }
            .screen-wrap .participant-sheet .card-signature .signature-image,
            .screen-wrap .participant-sheet .card-signature-space { height: 9mm; }
        }
    </style>
@endpush

@section('print-content')
    <form method="GET" action="{{ url()->current() }}" class="toolbar no-print">
        <input type="hidden" name="tampilkan" value="1">
        <h1>{{ $title }}</h1>
        <p>Klik Tampilkan Kartu untuk melihat hasil. Kosongkan filter untuk menampilkan seluruh siswa aktif.</p>
        <label>Kelas
            <select name="kelas_id">
                <option value="">Semua kelas</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->id }}" @selected($filters['kelas_id'] === $class->id)>{{ $class->nama }}</option>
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
        <button class="button" type="submit">Tampilkan Kartu</button>
        <a href="{{ route('portal.home') }}" class="button secondary">Kembali</a>
        @if ($students->isNotEmpty())
            <button type="button" class="button" onclick="printDocument()">Cetak Semua Kartu</button>
        @endif
    </form>

    @if (! $applied)
        <div class="empty-state no-print">Klik Tampilkan Kartu untuk melihat hasil.</div>
    @elseif ($students->isEmpty())
        <div class="empty-state no-print">Tidak ada siswa aktif yang cocok dengan filter.</div>
    @endif

    <div @class(['participant-cards', 'schedule-cards' => $mode === 'schedule'])>
    @foreach ($students->groupBy('kelas_id') as $classStudents)
        <section class="participant-class">
            <h2 class="participant-class-title no-print">{{ $classStudents->first()->kelas?->nama ?? 'Tanpa Kelas' }}</h2>
    @foreach ($classStudents->chunk(6) as $sheet)
        <div class="participant-sheet">
        @foreach ($sheet as $student)
        @if ($mode === 'schedule')
            @include('cetak.partials.jadwal-kelas', ['entries' => $classSchedules->get($student->kelas_id, collect())])
        @else
        <article class="student-card">
            <header class="card-header">
                <div class="school-logo">
                    @if ($identity?->logo_tut_wuri_path)
                        <img src="{{ asset('storage/'.$identity->logo_tut_wuri_path) }}" alt="Logo Tut Wuri / Dinas Pendidikan">
                    @else
                        <svg viewBox="0 0 64 64" fill="none" role="img" aria-label="Logo contoh Tut Wuri Handayani" width="44" height="44">
                            <circle cx="32" cy="32" r="28" fill="#EFF6FF" stroke="#1D4ED8" stroke-width="2"/>
                            <path d="M32 14l13 8v13c0 9-5.5 15-13 18-7.5-3-13-9-13-18V22l13-8z" fill="#1D4ED8"/>
                            <circle cx="32" cy="31" r="6" fill="#F59E0B"/>
                            <path d="M24 39h16" stroke="#FFF" stroke-width="2.5" stroke-linecap="round"/>
                        </svg>
                    @endif
                </div>
                <div class="card-header-text">
                    <h2>{{ $mode === 'login' ? 'KARTU LOGIN' : 'KARTU PESERTA' }}</h2>
                    <strong>{{ mb_strtoupper($activeExamType?->nama ?: 'UJIAN SEKOLAH') }}</strong>
                    <strong>{{ mb_strtoupper($identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU') }}</strong>
                    <strong>TAHUN PELAJARAN {{ $identity?->tahun_ajaran ?: '-' }}</strong>
                </div>
                <div class="school-logo">
                    @if ($identity?->logo_path)
                        <img src="{{ asset('storage/'.$identity->logo_path) }}" alt="Logo sekolah">
                    @else
                        <strong aria-label="Logo sekolah YP">YP</strong>
                    @endif
                </div>
            </header>
            <div class="card-body">
                <div class="student-photo">
                    @if ($student->foto_path)
                        <img src="{{ asset('storage/'.$student->foto_path) }}" alt="Foto {{ $student->nama }}">
                    @else
                        <i class="fa-solid fa-user" aria-hidden="true"></i>
                        <span>Foto 3x4</span>
                    @endif
                </div>
                <table class="card-identity" aria-label="Identitas peserta">
                    <tbody>
                        <tr><td>No. Peserta</td><td>:</td><td><strong>{{ $student->no_peserta ?: '-' }}</strong></td></tr>
                        <tr><td>Nama Lengkap</td><td>:</td><td><strong class="participant-name" title="{{ $student->nama }}">{{ $student->nama }}</strong></td></tr>
                        <tr><td>Kelas / Ruang</td><td>:</td><td>{{ $student->kelas?->nama ?? '-' }} / {{ $student->ruangan?->nama_ruang ?? '-' }}</td></tr>
                        <tr><td>Sesi</td><td>:</td><td>{{ $student->sesi?->kode_sesi ?? '-' }}</td></tr>
                        @if ($mode === 'login')
                        <tr><td>Username</td><td>:</td><td><strong>{{ $student->username }}</strong></td></tr>
                        <tr><td>Password</td><td>:</td><td>{{ $student->password_tampil ?? 'Diberikan terpisah' }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="card-signature">
                <strong>Kepala Sekolah</strong>
                @if ($identity?->ttd_kepsek_path)
                    <img class="signature-image" src="{{ asset('storage/'.$identity->ttd_kepsek_path) }}" alt="Tanda tangan kepala sekolah">
                @else
                    <div class="card-signature-space">(TTD)</div>
                @endif
                <strong><u>{{ $identity?->nama_kepsek ?: '-' }}</u></strong>
            </div>
        </article>
        @endif
        @endforeach
        </div>
    @endforeach
        </section>
    @endforeach
    </div>
    @if ($mode === 'schedule')
        <script>
            (() => {
                const alignScheduleEntries = () => {
                    document.querySelectorAll('.schedule-day').forEach((day) => {
                        const subjects = day.querySelectorAll('.schedule-subject');
                        const times = day.querySelectorAll('.schedule-time');

                        [...subjects, ...times].forEach((entry) => entry.style.minHeight = '');
                        subjects.forEach((subject, index) => {
                            const time = times[index];
                            const height = Math.max(subject.getBoundingClientRect().height, time.getBoundingClientRect().height);
                            subject.style.minHeight = time.style.minHeight = height + 'px';
                        });
                    });
                };

                window.addEventListener('resize', alignScheduleEntries);
                window.addEventListener('beforeprint', alignScheduleEntries);
                window.addEventListener('afterprint', alignScheduleEntries);
                document.fonts.ready.then(alignScheduleEntries);
            })();
        </script>
    @endif
@endsection
