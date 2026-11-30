@extends('layouts.portal')

@section('title', 'Jadwal & Sesi')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->has('jadwal'))
        <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first('jadwal') }}</div>
    @endif

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Jadwal &amp; Sesi Ujian</h1>
            <p class="mt-1 text-sm text-slate-500">Atur jadwal, peserta ujian, dan Global Token.</p>
        </div>
        <a href="{{ route('portal.schedules.create') }}" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-blue-700">+ Buat Jadwal</a>
    </div>

    <section class="mb-6 overflow-hidden rounded-2xl bg-slate-900 text-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-5 p-5 sm:p-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-blue-200">Global Token Ujian</p>
                <p class="mt-1 text-sm text-slate-300">Berlaku untuk seluruh peserta dan diperbarui otomatis saat masa berlaku habis.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <code class="rounded-lg border border-slate-700 bg-slate-950 px-4 py-2.5 font-mono text-xl font-extrabold tracking-[0.16em] text-amber-300">{{ $token->kode_token }}</code>
                <button id="copy-global-token" type="button" class="rounded-lg border border-slate-600 px-3 py-2.5 text-sm font-semibold text-slate-100 hover:bg-slate-800">Salin</button>
                <form action="{{ route('portal.schedules.token.refresh') }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-lg bg-blue-600 px-3 py-2.5 text-sm font-bold text-white hover:bg-blue-500">Perbarui Token</button>
                </form>
            </div>
            <div class="w-full border-t border-slate-700 pt-3 text-xs text-slate-300">
                Masa berlaku sampai <time id="token-expiry" data-expiry="{{ $token->berlaku_sampai->timestamp }}" data-server-now="{{ now()->timestamp }}">{{ $token->berlaku_sampai->format('d/m/Y H:i:s') }}</time>
                <span class="ml-2 text-amber-200">• Perbarui dalam <span id="token-countdown" class="font-mono font-bold">--:--</span></span>
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 p-4">
            <div>
                <h2 class="font-bold text-slate-900">Daftar Jadwal</h2>
                <p class="mt-1 text-xs text-slate-500">Peserta dibuat otomatis berdasarkan kelas sasaran bank soal dan sesi yang dipilih.</p>
            </div>
            <form method="GET" action="{{ route('portal.schedules.index') }}" class="flex flex-wrap items-end gap-2">
                <div>
                    <label for="cari" class="mb-1 block text-xs font-semibold text-slate-600">Cari bank, mapel, atau jenis ujian</label>
                    <input id="cari" name="cari" value="{{ $search }}" class="w-64 max-w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                </div>
                <div>
                    <label for="per_halaman" class="mb-1 block text-xs font-semibold text-slate-600">Data per halaman</label>
                    <select id="per_halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @foreach ([10, 20, 25, 100] as $jumlah)
                            <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">Terapkan</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Bank Soal / Mapel</th>
                        <th class="px-4 py-3">Jenis / Sesi</th>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Durasi</th>
                        <th class="px-4 py-3">Peserta</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($jadwal as $schedule)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <p class="font-bold text-slate-900">{{ $schedule->bankSoal->kode_bank }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $schedule->bankSoal->mataPelajaran->nama_mapel }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $schedule->jenisUjian->nama }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $schedule->sesi->nama_sesi }} ({{ $schedule->sesi->kode_sesi }})</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                <p>{{ $schedule->waktu_mulai->format('d/m/Y H:i') }}</p>
                                <p class="mt-0.5">s.d. {{ $schedule->waktu_selesai->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $schedule->lama_menit }} menit</td>
                            <td class="px-4 py-3 font-semibold text-slate-700">{{ $schedule->peserta_count }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $schedule->status_aktif ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $schedule->status_aktif ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2 whitespace-nowrap">
                                    <a href="{{ route('portal.schedules.participants', $schedule) }}" class="rounded-md border border-blue-200 px-2.5 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-50">Peserta</a>
                                    <a href="{{ route('portal.schedules.edit', $schedule) }}" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50">Edit</a>
                                    <form action="{{ route('portal.schedules.destroy', $schedule) }}" method="POST" onsubmit="return confirm('Hapus jadwal ini dan daftar peserta yang belum mulai?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-md border border-red-200 px-2.5 py-1.5 text-xs font-bold text-red-700 hover:bg-red-50">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada jadwal ujian yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $jadwal->links() }}</div>
    </section>

    <script>
        (() => {
            const expiry = document.getElementById('token-expiry');
            const countdown = document.getElementById('token-countdown');
            const serverNow = Number(expiry.dataset.serverNow);
            const pageLoadedAt = performance.now();
            const updateCountdown = () => {
                const elapsed = Math.floor((performance.now() - pageLoadedAt) / 1000);
                const remaining = Number(expiry.dataset.expiry) - serverNow - elapsed;
                if (remaining <= 0) {
                    countdown.textContent = '00:00';
                    window.location.reload();
                    return;
                }
                countdown.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
            };
            updateCountdown();
            window.setInterval(updateCountdown, 1000);

            document.getElementById('copy-global-token').addEventListener('click', async (event) => {
                try {
                    await navigator.clipboard.writeText(@json($token->kode_token));
                    event.currentTarget.textContent = 'Tersalin';
                    window.setTimeout(() => event.currentTarget.textContent = 'Salin', 1800);
                } catch (error) {
                    event.currentTarget.textContent = 'Gagal menyalin';
                    window.setTimeout(() => event.currentTarget.textContent = 'Salin', 1800);
                }
            });
        })();
    </script>
@endsection
