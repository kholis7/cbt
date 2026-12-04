@extends('layouts.portal')

@section('title', 'Monitoring Peserta')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->has('sesi'))
        <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first('sesi') }}</div>
    @endif

    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Monitoring Peserta</h1>
            <p class="mt-1 text-sm text-slate-500">Pantau progres, heartbeat, dan status sesi ujian peserta.</p>
        </div>
        <a href="{{ route('portal.monitoring.index', request()->query()) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Perbarui sekarang</a>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/70 px-4 py-3">
            <p class="text-xs text-slate-600">Data diperbarui otomatis setiap 15 detik. Reset sesi menghapus jawaban dan nilai tersimpan.</p>
            <form method="GET" action="{{ route('portal.monitoring.index') }}" class="flex items-center gap-2 text-sm">
                <label for="per_halaman" class="text-xs text-slate-500">Tampilkan</label>
                <select id="per_halaman" name="per_halaman" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                    @foreach ([10, 25, 50, 100] as $jumlah)
                        <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }}</option>
                    @endforeach
                </select>
                <span class="text-xs text-slate-500">per halaman</span>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="w-12 px-4 py-3 text-center">No</th>
                        <th class="px-4 py-3">NIS / Nama</th>
                        <th class="px-4 py-3">Kelas</th>
                        <th class="px-4 py-3">Mata Pelajaran / Jadwal</th>
                        <th class="px-4 py-3">Progres</th>
                        <th class="px-4 py-3">Status / Heartbeat</th>
                        <th class="px-4 py-3 text-right">Aksi Proktor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($peserta as $index => $record)
                        @php
                            $totalSoal = $record->jadwal->bankSoal->butir_soal_count;
                            $jumlahJawaban = $record->jawaban_count;
                            $persentase = $totalSoal > 0 ? min(100, (int) round($jumlahJawaban / $totalSoal * 100)) : 0;
                            $statusStyle = match ($record->status) {
                                'Terkunci' => 'border-red-200 bg-red-100 text-red-800',
                                'Selesai' => 'border-emerald-200 bg-emerald-100 text-emerald-800',
                                default => 'border-blue-200 bg-blue-100 text-blue-800',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 text-center font-mono text-xs font-semibold text-slate-500">{{ $peserta->firstItem() + $index }}</td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-900">{{ $record->siswa->nama }}</p>
                                <p class="mt-0.5 font-mono text-xs text-slate-500">{{ $record->siswa->no_peserta ?? $record->siswa->username }}</p>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $record->siswa->kelas?->nama ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $record->jadwal->bankSoal->mataPelajaran->nama_mapel }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $record->jadwal->jenisUjian->nama }} · {{ $record->jadwal->sesi->kode_sesi }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="mb-1 flex items-center justify-between gap-3 text-xs">
                                    <span class="font-semibold text-slate-700">{{ $jumlahJawaban }}/{{ $totalSoal }} soal</span>
                                    <span class="font-mono text-slate-500">{{ $persentase }}%</span>
                                </div>
                                <div class="h-1.5 w-32 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-blue-600" style="width: {{ $persentase }}%"></div>
                                </div>
                                @if ($record->jumlah_pelanggaran > 0)
                                    <p class="mt-1 text-[11px] text-red-700">{{ $record->jumlah_pelanggaran }}x pelanggaran fokus</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-bold {{ $statusStyle }}">{{ $record->status }}</span>
                                <p class="mt-1 text-xs text-slate-500">
                                    @if ($record->heartbeat_terakhir)
                                        Heartbeat {{ $record->heartbeat_terakhir->diffForHumans() }}
                                    @else
                                        Belum ada heartbeat
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-2 whitespace-nowrap">
                                    @if ($record->status === 'Terkunci' && ! $record->selesai_pada)
                                        <form action="{{ route('portal.monitoring.unlock', $record) }}" method="POST" onsubmit="return confirm('Buka kunci sesi peserta ini?')">
                                            @csrf
                                            <button type="submit" class="rounded-md bg-amber-500 px-2.5 py-1.5 text-xs font-bold text-slate-950 hover:bg-amber-400">Buka Kunci</button>
                                        </form>
                                    @endif
                                    <form action="{{ route('portal.monitoring.end-login', $record) }}" method="POST" onsubmit="return confirm('Akhiri sesi login peserta agar bisa masuk dari perangkat lain? Jawaban yang tersimpan akan tetap ada.')">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-blue-300 px-2.5 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50">Akhiri Sesi Login</button>
                                    </form>
                                    <form action="{{ route('portal.monitoring.reset', $record) }}" method="POST" onsubmit="return confirm('Reset sesi ini? Semua jawaban dan nilai tersimpan akan dihapus permanen.')">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Reset Sesi</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center">
                                <p class="font-semibold text-slate-700">Tidak ada pengerjaan pada jadwal yang sedang dipantau.</p>
                                <p class="mt-1 text-sm text-slate-500">Peserta akan muncul di sini setelah mulai mengerjakan ujian.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $peserta->links() }}</div>
    </section>

    <script>
        window.setTimeout(() => window.location.reload(), 15000);
    </script>
@endsection
