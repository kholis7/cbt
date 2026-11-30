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
                <div class="grid gap-5 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="bank_soal_id" class="mb-1.5 block text-sm font-semibold">Bank Soal</label>
                        <select id="bank_soal_id" name="bank_soal_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                            <option value="">Pilih bank soal aktif</option>
                            @foreach ($options['bankSoal'] as $bank)
                                <option value="{{ $bank->id }}" @selected((string) old('bank_soal_id', $schedule->bank_soal_id) === (string) $bank->id)>
                                    {{ $bank->kode_bank }} — {{ $bank->mataPelajaran->nama_mapel }} ({{ $bank->butir_soal_count }} soal, {{ $bank->kelas->count() }} kelas)
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-sm text-slate-500">Bank kosong bisa dijadwalkan. Isi soal dan atur komposisinya sebelum peserta mulai ujian.</p>
                        @error('bank_soal_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="jenis_ujian_id" class="mb-1.5 block text-sm font-semibold">Jenis Ujian</label>
                        <select id="jenis_ujian_id" name="jenis_ujian_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Pilih jenis ujian aktif</option>
                            @foreach ($options['jenisUjian'] as $jenis)
                                <option value="{{ $jenis->id }}" @selected((string) old('jenis_ujian_id', $schedule->jenis_ujian_id) === (string) $jenis->id) @disabled(! $jenis->status_aktif && $schedule->jenis_ujian_id !== $jenis->id)>{{ $jenis->nama }}{{ $jenis->status_aktif ? '' : ' — Nonaktif' }}</option>
                            @endforeach
                        </select>
                        @error('jenis_ujian_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="sesi_id" class="mb-1.5 block text-sm font-semibold">Sesi Ujian</label>
                        <select id="sesi_id" name="sesi_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Pilih sesi aktif</option>
                            @foreach ($options['sesi'] as $sesi)
                                <option value="{{ $sesi->id }}" @selected((string) old('sesi_id', $schedule->sesi_id) === (string) $sesi->id) @disabled(! $sesi->status_aktif && $schedule->sesi_id !== $sesi->id)>{{ $sesi->kode_sesi }} — {{ $sesi->nama_sesi }}{{ $sesi->status_aktif ? '' : ' — Nonaktif' }}</option>
                            @endforeach
                        </select>
                        @error('sesi_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="waktu_mulai" class="mb-1.5 block text-sm font-semibold">Waktu Mulai</label>
                        <input id="waktu_mulai" name="waktu_mulai" type="datetime-local" required value="{{ old('waktu_mulai', $schedule->waktu_mulai?->format('Y-m-d\TH:i')) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('waktu_mulai')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="waktu_selesai" class="mb-1.5 block text-sm font-semibold">Waktu Selesai</label>
                        <input id="waktu_selesai" name="waktu_selesai" type="datetime-local" required value="{{ old('waktu_selesai', $schedule->waktu_selesai?->format('Y-m-d\TH:i')) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('waktu_selesai')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="lama_menit" class="mb-1.5 block text-sm font-semibold">Durasi</label>
                        <div class="flex items-center gap-2">
                            <input id="lama_menit" type="number" readonly value="{{ old('lama_menit', $schedule->lama_menit) }}" class="w-32 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-bold text-slate-700">
                            <span class="text-sm text-slate-500">menit (dihitung otomatis)</span>
                        </div>
                    </div>
                    <div>
                        <label for="minimal_selesai_menit" class="mb-1.5 block text-sm font-semibold">Waktu Minimal Pengerjaan</label>
                        <div class="flex items-center gap-2">
                            <input id="minimal_selesai_menit" name="minimal_selesai_menit" type="number" min="0" max="65535" required value="{{ old('minimal_selesai_menit', $schedule->minimal_selesai_menit ?? 0) }}" class="w-32 rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <span class="text-sm text-slate-500">menit</span>
                        </div>
                        @error('minimal_selesai_menit')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="pengawas_id" class="mb-1.5 block text-sm font-semibold">Pengawas Ruang</label>
                        <select id="pengawas_id" name="pengawas_id" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                            <option value="">Belum ditentukan</option>
                            @foreach ($options['pengawas'] as $pengawas)
                                <option value="{{ $pengawas->id }}" @selected((string) old('pengawas_id', $schedule->pengawas_id) === (string) $pengawas->id)>{{ $pengawas->nama }}{{ $pengawas->nip ? ' — '.$pengawas->nip : '' }}</option>
                            @endforeach
                        </select>
                        @error('pengawas_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="kkm" class="mb-1.5 block text-sm font-semibold">Nilai KKM</label>
                        <input id="kkm" name="kkm" type="number" min="0" max="100" step="0.01" required value="{{ old('kkm', $schedule->kkm ?? 75) }}" class="w-32 rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('kkm')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <span class="mb-1.5 block text-sm font-semibold">Batas Pelanggaran Fokus</span>
                        <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">{{ $batasFokusDetik }} detik <span class="text-slate-500">(dari Pengaturan Sistem)</span></p>
                    </div>
                    <div>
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
                <h2 class="mb-1 text-lg font-bold text-slate-900">Opsi Pelaksanaan</h2>
                <p class="mb-4 text-sm text-slate-500">Pengaturan ini berlaku untuk seluruh peserta dalam jadwal.</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        'acak_soal' => 'Acak urutan soal',
                        'acak_opsi' => 'Acak opsi jawaban',
                        'pakai_token' => 'Wajib memasukkan Global Token',
                        'tampil_hasil' => 'Tampilkan hasil setelah ujian',
                        'izinkan_reset_login' => 'Izinkan reset login',
                        'ulang_kkm' => 'Izinkan ujian ulang jika nilai di bawah KKM',
                    ] as $field => $label)
                        <label class="flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked((bool) old($field, $schedule->{$field} ?? in_array($field, ['acak_soal', 'acak_opsi', 'pakai_token', 'tampil_hasil', 'izinkan_reset_login'], true))) class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-600">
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
                if (!start.value || !end.value) {
                    duration.value = '';
                    return;
                }
                const minutes = Math.floor((new Date(end.value) - new Date(start.value)) / 60000);
                duration.value = minutes > 0 ? minutes : 0;
            };
            start.addEventListener('change', calculate);
            end.addEventListener('change', calculate);
            calculate();
        })();
    </script>
@endsection
