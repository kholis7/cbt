@extends('layouts.portal')

@section('title', ($schedule->exists ? 'Edit' : 'Buat').' Jadwal Ujian')

@section('content')
    @if ($errors->any())
        <div role="alert" class="mx-auto mb-5 max-w-5xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Periksa kembali data jadwal.</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mx-auto max-w-5xl">
        <div class="mb-5">
            <a href="{{ route('portal.schedules.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">← Kembali ke Jadwal &amp; Sesi</a>
            <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900">{{ $schedule->exists ? 'Edit Jadwal Ujian' : 'Buat Jadwal Ujian' }}</h1>
            <p class="mt-1 text-sm text-slate-500">Peserta akan ditentukan otomatis dari sasaran kelas bank soal dan sesi ujian.</p>
        </div>

        <form action="{{ $schedule->exists ? route('portal.schedules.update', $schedule) : route('portal.schedules.store') }}" method="POST" class="space-y-5">
            @csrf
            @if ($schedule->exists)
                @method('PUT')
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-lg font-bold text-slate-900">Informasi Jadwal</h2>
                <div class="grid items-start gap-4 sm:grid-cols-2 md:grid-cols-[2fr_1fr_1fr] mb-4">
                    <div class="min-w-0">
                        <label for="bank_soal_id" class="mb-1.5 block text-sm font-semibold">Bank Soal</label>
                        <select id="bank_soal_id" name="bank_soal_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                            <option value="">Pilih bank soal aktif</option>
                            @foreach ($options['bankSoal'] as $bank)
                                <option value="{{ $bank->id }}" @selected((string) old('bank_soal_id', $schedule->bank_soal_id) === (string) $bank->id)>
                                    {{ $bank->kode_bank }} — {{ $bank->mataPelajaran->nama_mapel }} ({{ $bank->butir_soal_count }} soal, {{ $bank->kelas->count() }} kelas){{ ($bank->jadwal_ujian_exists ?? false) ? ' — Sudah dijadwalkan' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('bank_soal_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <label for="jenis_ujian_id" class="mb-1.5 block text-sm font-semibold">Jenis Ujian</label>
                        <select id="jenis_ujian_id" name="jenis_ujian_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Pilih jenis ujian aktif</option>
                            @foreach ($options['jenisUjian'] as $jenis)
                                <option value="{{ $jenis->id }}" @selected((string) old('jenis_ujian_id', $schedule->jenis_ujian_id) === (string) $jenis->id) @disabled(! $jenis->status_aktif && $schedule->jenis_ujian_id !== $jenis->id)>{{ $jenis->nama }}{{ $jenis->status_aktif ? '' : ' — Nonaktif' }}</option>
                            @endforeach
                        </select>
                        @error('jenis_ujian_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <label for="sesi_id" class="mb-1.5 block text-sm font-semibold">Sesi Ujian</label>
                        <select id="sesi_id" name="sesi_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Pilih sesi aktif</option>
                            @foreach ($options['sesi'] as $sesi)
                                <option value="{{ $sesi->id }}" @selected((string) old('sesi_id', $schedule->sesi_id) === (string) $sesi->id) @disabled(! $sesi->status_aktif && $schedule->sesi_id !== $sesi->id)>{{ $sesi->kode_sesi }} — {{ $sesi->nama_sesi }}{{ $sesi->status_aktif ? '' : ' — Nonaktif' }}</option>
                            @endforeach
                        </select>
                        @error('sesi_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-4">
                    <div class="min-w-0">
                        <label for="waktu_mulai" class="mb-1.5 block text-sm font-semibold">Waktu Mulai</label>
                        <input id="waktu_mulai" name="waktu_mulai" type="datetime-local" required value="{{ old('waktu_mulai', $schedule->waktu_mulai?->format('Y-m-d\TH:i')) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('waktu_mulai')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <label for="lama_menit" class="mb-1.5 block text-sm font-semibold">Durasi (menit)</label>
                        <input id="lama_menit" name="lama_menit" type="number" min="1" max="65535" required value="{{ old('lama_menit', $schedule->lama_menit) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('lama_menit')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <label for="waktu_selesai" class="mb-1.5 block text-sm font-semibold">Waktu Selesai</label>
                        <input id="waktu_selesai" type="datetime-local" readonly value="{{ $schedule->waktu_selesai?->format('Y-m-d\TH:i') }}" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                    </div>
                    <div class="min-w-0">
                        <label for="minimal_selesai_menit" class="mb-1.5 block text-sm font-semibold">Waktu Minimal Pengerjaan</label>
                        <div class="flex items-center gap-2">
                            <input id="minimal_selesai_menit" name="minimal_selesai_menit" type="number" min="0" max="65535" required value="{{ old('minimal_selesai_menit', $schedule->minimal_selesai_menit ?? 0) }}" class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <span class="text-sm text-slate-500">menit</span>
                        </div>
                        @error('minimal_selesai_menit')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="min-w-0">
                        <span class="mb-1.5 block text-sm font-semibold">Batas Pelanggaran Fokus</span>
                        <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">{{ $batasFokusDetik }} detik <span class="text-slate-500">(dari Pengaturan Sistem)</span></p>
                    </div>
                    <div class="min-w-0">
                        <label for="kkm" class="mb-1.5 block text-sm font-semibold">Nilai KKM</label>
                        <input id="kkm" name="kkm" type="number" min="0" max="100" step="0.01" required value="{{ old('kkm', $schedule->kkm ?? 75) }}" class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('kkm')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <label for="pengawas_id" class="mb-1.5 block text-sm font-semibold">Pengawas Ruang</label>
                        <select id="pengawas_id" name="pengawas_id" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Belum ditentukan</option>
                            @foreach ($options['pengawas'] as $pengawas)
                                <option value="{{ $pengawas->id }}" @selected((string) old('pengawas_id', $schedule->pengawas_id) === (string) $pengawas->id)>{{ $pengawas->nama }}{{ $pengawas->nip ? ' — '.$pengawas->nip : '' }}</option>
                            @endforeach
                        </select>
                        @error('pengawas_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="min-w-0">
                        <span class="mb-1.5 block text-sm font-semibold">Status Jadwal</span>
                        <label class="flex min-h-[42px] items-center gap-2">
                            <input type="hidden" name="status_aktif" value="0">
                            <input type="checkbox" name="status_aktif" value="1" @checked((bool) old('status_aktif', $schedule->status_aktif ?? true)) class="rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                            <span class="text-sm text-slate-700">Jadwal aktif dan dapat diikuti</span>
                        </label>
                        @error('status_aktif')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-lg font-bold text-slate-900">Opsi Pelaksanaan</h2>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
                    @foreach ([
                        'acak_soal' => 'Acak Soal',
                        'tampil_hasil' => 'Tampilkan Hasil',
                        'acak_opsi' => 'Acak Opsi',
                        'pakai_token' => 'Token',
                        'izinkan_reset_login' => 'Reset',
                        'ulang_kkm' => 'Ulang',
                    ] as $field => $label)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked((bool) old($field, $schedule->{$field} ?? in_array($field, ['acak_soal', 'acak_opsi', 'pakai_token', 'tampil_hasil', 'izinkan_reset_login'], true))) class="shrink-0 rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </section>

            <div class="flex justify-end gap-3">
                <a href="{{ route('portal.schedules.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">{{ $schedule->exists ? 'Simpan Perubahan' : 'Simpan Jadwal' }}</button>
            </div>
        </form>
    </div>

    <script>
        (() => {
            const start = document.getElementById('waktu_mulai');
            const end = document.getElementById('waktu_selesai');
            const duration = document.getElementById('lama_menit');
            const calculate = () => {
                const minutes = duration.valueAsNumber;
                if (!start.value || !Number.isInteger(minutes) || minutes < 1 || minutes > 65535) {
                    end.value = '';
                    return;
                }

                // Use UTC for arithmetic on the entered school-local date and time.
                const startsAt = Date.parse(start.value + 'Z');
                end.value = new Date(startsAt + minutes * 60000).toISOString().slice(0, 16);
            };
            start.addEventListener('input', calculate);
            duration.addEventListener('input', calculate);
            calculate();
        })();
    </script>
@endsection
