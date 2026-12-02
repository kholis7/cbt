<article class="student-card schedule-card">
    <h3>JADWAL UJIAN &middot; {{ $student->kelas?->nama ?? 'Tanpa Kelas' }}</h3>
    @if ($entries->isEmpty())
        <p>Belum ada jadwal ujian untuk kelas ini.</p>
    @else
        @php
            $split = $entries->count() > 8;
            $entriesPerDate = $entries->countBy(fn ($entry) => $entry->waktu_mulai->toDateString());
            $previousDate = null;
        @endphp
        <div @class(['schedule-tables', 'split' => $split])>
            @foreach ($entries->chunk($split ? (int) ceil($entries->count() / 2) : $entries->count()) as $column)
                <table>
                    <thead>
                        <tr><th>Tanggal</th><th>Mata Pelajaran</th><th>Waktu</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($column as $entry)
                            @php($date = $entry->waktu_mulai->toDateString())
                            <tr>
                                <td>{{ $date !== $previousDate ? $entry->waktu_mulai->format('d/m/y') : '' }}</td>
                                <td>{{ $entriesPerDate[$date] > 1 ? '- ' : '' }}{{ $entry->bankSoal->mataPelajaran->nama_mapel }}</td>
                                <td>{{ $entry->waktu_mulai->format('H.i') }}&ndash;{{ $entry->waktu_selesai->format('H.i') }}</td>
                            </tr>
                            @php($previousDate = $date)
                        @endforeach
                    </tbody>
                </table>
            @endforeach
        </div>
    @endif
</article>
