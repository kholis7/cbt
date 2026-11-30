<form method="GET" action="{{ $filterAction }}" class="toolbar no-print">
    <h1>{{ $filterTitle }}</h1>
    <p>Jadwal diperlukan untuk menentukan peserta dan data ujian yang dicetak.</p>
    <label>Jadwal Ujian
        <select name="jadwal_id" required>
            <option value="">Pilih jadwal</option>
            @foreach ($scheduleOptions as $option)
                <option value="{{ $option->id }}" @selected($filters['jadwal_id'] === $option->id)>
                    {{ $option->bankSoal->mataPelajaran->nama_mapel }} · {{ $option->jenisUjian->nama }} · {{ $option->waktu_mulai->format('d/m/Y H:i') }}
                </option>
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
    <button type="submit" class="button">Tampilkan</button>
    <a href="{{ route('portal.home') }}" class="button secondary">Kembali</a>
</form>
