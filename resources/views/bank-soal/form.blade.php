@extends('layouts.portal')

@section('title', ($bankSoal->exists ? 'Edit' : 'Tambah').' Bank Soal')

@section('content')
    @if ($errors->any())
        <div role="alert" class="mx-auto mb-5 max-w-5xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Periksa kembali data yang dimasukkan.</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ $bankSoal->exists ? route('portal.question-banks.update', $bankSoal->id) : route('portal.question-banks.store') }}" method="POST" class="mx-auto max-w-5xl space-y-5">
        @csrf
        @if ($bankSoal->exists)
            @method('PUT')
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-5">
                <h2 class="text-lg font-bold">{{ $bankSoal->exists ? 'Edit Bank Soal' : 'Informasi Bank Soal' }}</h2>
                <p class="mt-1 text-sm text-slate-500">Tentukan identitas, mata pelajaran, guru pengampu, dan sasaran peserta.</p>
            </div>

            <div class="grid gap-5 md:grid-cols-2">
                <div>
                    <label for="kode_bank" class="mb-1.5 block text-sm font-semibold">Kode Bank</label>
                    <input id="kode_bank" name="kode_bank" value="{{ old('kode_bank', $bankSoal->kode_bank) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm uppercase focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('kode_bank')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="mapel_id" class="mb-1.5 block text-sm font-semibold">Mata Pelajaran</label>
                    <select id="mapel_id" name="mapel_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="">Pilih mata pelajaran</option>
                        @foreach ($options['mataPelajaran'] as $mapel)
                            <option value="{{ $mapel->id }}" @selected((string) old('mapel_id', $bankSoal->mapel_id) === (string) $mapel->id)>{{ $mapel->kode_mapel }} — {{ $mapel->nama_mapel }}</option>
                        @endforeach
                    </select>
                    @error('mapel_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>

                @if (auth()->user()->peran === 'admin')
                    <div>
                        <label for="guru_id" class="mb-1.5 block text-sm font-semibold">Guru Pengampu</label>
                        <select id="guru_id" name="guru_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                            <option value="">Pilih guru aktif</option>
                            @foreach ($options['guru'] as $guru)
                                <option value="{{ $guru->id }}" @selected((string) old('guru_id', $bankSoal->guru_id) === (string) $guru->id)>{{ $guru->nama }}{{ $guru->nip ? ' — '.$guru->nip : '' }}</option>
                            @endforeach
                        </select>
                        @error('guru_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                @else
                    <div>
                        <span class="mb-1.5 block text-sm font-semibold">Guru Pengampu</span>
                        <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">{{ auth()->user()->nama }}</p>
                    </div>
                @endif

                <div>
                    <label for="opsi_pg" class="mb-1.5 block text-sm font-semibold">Jumlah Opsi Pilihan Ganda</label>
                    <select id="opsi_pg" name="opsi_pg" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @foreach ([4, 5] as $jumlahOpsi)
                            <option value="{{ $jumlahOpsi }}" @selected((string) old('opsi_pg', $bankSoal->opsi_pg) === (string) $jumlahOpsi)>{{ $jumlahOpsi }} Opsi</option>
                        @endforeach
                    </select>
                    @error('opsi_pg')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>

                <div>
                    <span class="mb-1.5 block text-sm font-semibold">Status Bank Soal</span>
                    <input type="hidden" name="status_aktif" value="0">
                    <label class="flex min-h-[42px] items-center gap-2 text-sm">
                        <input type="checkbox" name="status_aktif" value="1" @checked((bool) old('status_aktif', $bankSoal->status_aktif))
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                        Bank soal aktif
                    </label>
                    @error('status_aktif')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Target Jurusan dan Kelas</h2>
            <p class="mt-1 text-sm text-slate-500">Pilih setidaknya satu kelas pada setiap jurusan yang dipilih.</p>

            <div class="mt-5 grid gap-6 md:grid-cols-2">
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">Jurusan</legend>
                    <div class="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-slate-200 p-3">
                        @php($selectedKejuruan = old('kejuruan_ids', $bankSoal->exists ? $bankSoal->kejuruan->modelKeys() : []))
                        @php($selectedKejuruan = is_array($selectedKejuruan) ? $selectedKejuruan : [])
                        @forelse ($options['kejuruan'] as $kejuruan)
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="kejuruan_ids[]" value="{{ $kejuruan->id }}" @checked(in_array($kejuruan->id, $selectedKejuruan)) class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                                <span><span class="font-medium">{{ $kejuruan->nama }}</span> <span class="text-slate-500">({{ $kejuruan->kode }})</span></span>
                            </label>
                        @empty
                            <p class="text-sm text-slate-500">Belum ada data jurusan.</p>
                        @endforelse
                    </div>
                    @error('kejuruan_ids')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @error('kejuruan_ids.*')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </fieldset>

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">Kelas</legend>
                    <div class="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-slate-200 p-3">
                        @php($selectedKelas = old('kelas_ids', $bankSoal->exists ? $bankSoal->kelas->modelKeys() : []))
                        @php($selectedKelas = is_array($selectedKelas) ? $selectedKelas : [])
                        @forelse ($options['kelas'] as $kelas)
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="kelas_ids[]" value="{{ $kelas->id }}" @checked(in_array($kelas->id, $selectedKelas)) class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                                <span><span class="font-medium">{{ $kelas->nama }}</span> <span class="text-slate-500">({{ $kelas->kejuruan?->nama ?? 'Tanpa jurusan' }})</span></span>
                            </label>
                        @empty
                            <p class="text-sm text-slate-500">Belum ada data kelas.</p>
                        @endforelse
                    </div>
                    @error('kelas_ids')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @error('kelas_ids.*')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </fieldset>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="text-lg font-bold">Komposisi Tipe Soal</h2>
                <p class="mt-1 text-sm text-slate-500">Bank bisa disimpan dengan semua nilai 0. Sebelum digunakan untuk ujian, atur jumlah tampil dan total bobot 100%. Jumlah tampil tidak boleh melebihi jumlah dibuat.</p>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-3 py-3">Tipe Soal</th>
                            <th scope="col" class="px-3 py-3">Jumlah Dibuat</th>
                            <th scope="col" class="px-3 py-3">Jumlah Tampil</th>
                            <th scope="col" class="px-3 py-3">Bobot (%)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($tipeSoal as $tipe => $label)
                            @php($komposisi = old("komposisi.{$tipe}", $bankSoal->komposisi_json[$tipe] ?? ['created' => 0, 'shown' => 0, 'weight' => 0]))
                            @php($komposisi = is_array($komposisi) ? $komposisi : [])
                            <tr>
                                <th scope="row" class="px-3 py-3 font-semibold">{{ $label }}</th>
                                @foreach (['created' => 'Dibuat', 'shown' => 'Tampil', 'weight' => 'Bobot'] as $field => $fieldLabel)
                                    <td class="px-3 py-2">
                                        <label class="sr-only" for="komposisi_{{ strtolower($tipe) }}_{{ $field }}">{{ $fieldLabel }} — {{ $label }}</label>
                                        <input id="komposisi_{{ strtolower($tipe) }}_{{ $field }}" name="komposisi[{{ $tipe }}][{{ $field }}]" type="number" min="0" max="{{ $field === 'weight' ? 100 : 65535 }}" value="{{ $komposisi[$field] ?? 0 }}" required
                                            class="w-28 rounded-lg border border-slate-300 px-2.5 py-2 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                                        @error("komposisi.{$tipe}.{$field}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('komposisi')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <div class="flex justify-end gap-3">
            <a href="{{ route('portal.question-banks.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan Bank Soal</button>
        </div>
    </form>
@endsection
