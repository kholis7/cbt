<article class="student-card schedule-card">
    <h3 class="schedule-watermark">JADWAL UJIAN &middot; {{ $student->kelas?->nama ?? 'Tanpa Kelas' }}</h3>
    @if ($entries->isEmpty())
        <p>Belum ada jadwal ujian untuk kelas ini.</p>
    @else
        @php
            $days = $entries->groupBy(fn ($entry) => $entry->waktu_mulai->toDateString());
            $split = $entries->count() > 8 && $days->count() > 1;
        @endphp
        <div @class(['schedule-tables', 'split' => $split])>
            @foreach ($days->split($split ? 2 : 1) as $column)
                <table>
                    <thead>
                        <tr><th>MATA PELAJARAN</th><th>WAKTU</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($column as $day)
                            <tr class="schedule-day">
                                <td colspan="2">TANGGAL : {{ $day->first()->waktu_mulai->format('d/m/y') }}</td>
                            </tr>
                            @foreach ($day as $entry)
                                <tr>
                                    <td>- {{ $entry->bankSoal->mataPelajaran->nama_mapel }}</td>
                                    <td>{{ $entry->waktu_mulai->format('H.i') }}&ndash;{{ $entry->waktu_selesai->format('H.i') }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            @endforeach
        </div>
    @endif
</article>
