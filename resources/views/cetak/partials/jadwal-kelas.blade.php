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
                        <tr><th>Tanggal</th><th>Mata Pelajaran</th><th>Waktu</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($column as $day)
                            <tr class="schedule-day">
                                <td>{{ $day->first()->waktu_mulai->format('d/m/y') }}</td>
                                <td>
                                    @foreach ($day as $entry)
                                        <div class="schedule-subject">{{ $day->count() > 1 ? '- ' : '' }}{{ $entry->bankSoal->mataPelajaran->nama_mapel }}</div>
                                    @endforeach
                                </td>
                                <td>
                                    @foreach ($day as $entry)
                                        <div class="schedule-time">{{ $entry->waktu_mulai->format('H.i') }}&ndash;{{ $entry->waktu_selesai->format('H.i') }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endforeach
        </div>
    @endif
</article>
