@extends('layouts.portal')

@section('title', ($user->exists ? 'Edit' : 'Tambah').' Data '.($peran === 'siswa' ? 'Siswa' : 'Guru'))

@section('content')
    @php($siswa = $peran === 'siswa')
    <form
        action="{{ $user->exists ? route('portal.master-data.pengguna.update', ['peran' => $peran, 'user' => $user->id]) : route('portal.master-data.pengguna.store', ['peran' => $peran]) }}"
        method="POST"
        @if ($siswa) enctype="multipart/form-data" @endif
        class="mx-auto max-w-4xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
    >
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif

        <div>
            <h2 class="text-lg font-bold">{{ $user->exists ? 'Edit' : 'Tambah' }} Data {{ $siswa ? 'Siswa' : 'Guru' }}</h2>
            <p class="mt-1 text-sm text-slate-500">
                @if ($siswa)
                    Level dan jurusan siswa ditentukan dari kelas yang dipilih.
                @else
                    Kata sandi selalu disimpan dalam bentuk hash dan tidak bisa dibaca kembali.
                @endif
            </p>
        </div>

        @if ($siswa)
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="no_peserta" class="mb-1.5 block text-sm font-semibold">No. Peserta</label>
                    <input id="no_peserta" name="no_peserta" value="{{ old('no_peserta', $user->no_peserta) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('no_peserta')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="nama" class="mb-1.5 block text-sm font-semibold">Nama Lengkap Siswa</label>
                    <input id="nama" name="nama" value="{{ old('nama', $user->nama) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('nama')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="kelas_id" class="mb-1.5 block text-sm font-semibold">Kelas (menentukan level dan jurusan)</label>
                    <select id="kelas_id" name="kelas_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="">Pilih kelas</option>
                        @foreach ($options['kelas'] as $kelas)
                            <option value="{{ $kelas->id }}" @selected((string) old('kelas_id', $user->kelas_id) === (string) $kelas->id)>
                                {{ $kelas->nama }} — {{ $kelas->level->nama }} / {{ $kelas->kejuruan->nama }}
                            </option>
                        @endforeach
                    </select>
                    @error('kelas_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @if ($options['kelas']->isEmpty())
                        <p class="mt-1 text-xs text-amber-700">Tambahkan Data Kelas terlebih dahulu.</p>
                    @endif
                </div>
                <div>
                    <label for="sesi_id" class="mb-1.5 block text-sm font-semibold">Sesi</label>
                    <select id="sesi_id" name="sesi_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="">Pilih sesi</option>
                        @foreach ($options['sesi'] as $sesi)
                            <option value="{{ $sesi->id }}" @selected((string) old('sesi_id', $user->sesi_id) === (string) $sesi->id)>{{ $sesi->kode_sesi }} — {{ $sesi->nama_sesi }}</option>
                        @endforeach
                    </select>
                    @error('sesi_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @if ($options['sesi']->isEmpty())
                        <p class="mt-1 text-xs text-amber-700">Tambahkan Data Sesi aktif terlebih dahulu.</p>
                    @endif
                </div>
                <div>
                    <label for="ruangan_id" class="mb-1.5 block text-sm font-semibold">Ruangan</label>
                    <select id="ruangan_id" name="ruangan_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="">Pilih ruangan</option>
                        @foreach ($options['ruangan'] as $ruangan)
                            <option value="{{ $ruangan->id }}" @selected((string) old('ruangan_id', $user->ruangan_id) === (string) $ruangan->id)>{{ $ruangan->kode_ruang }} — {{ $ruangan->nama_ruang }}</option>
                        @endforeach
                    </select>
                    @error('ruangan_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @if ($options['ruangan']->isEmpty())
                        <p class="mt-1 text-xs text-amber-700">Tambahkan Data Ruangan terlebih dahulu.</p>
                    @endif
                </div>
                <div>
                    <label for="id_server" class="mb-1.5 block text-sm font-semibold">Server</label>
                    <input id="id_server" name="id_server" value="{{ old('id_server', $user->id_server) }}" maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('id_server')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="username" class="mb-1.5 block text-sm font-semibold">Username (NIS)</label>
                    <input id="username" name="username" value="{{ old('username', $user->username) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 font-mono text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('username')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-sm font-semibold">{{ $user->exists ? 'Kata Sandi Baru (opsional)' : 'Kata Sandi' }}</label>
                    <input id="password" name="password" type="password" @required(! $user->exists) autocomplete="new-password"
                        placeholder="{{ $user->exists ? 'Kosongkan jika tidak ingin mengganti' : 'Minimal 8 karakter' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="status_aktif" class="mb-1.5 block text-sm font-semibold">Status</label>
                    <select id="status_aktif" name="status_aktif" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="Aktif" @selected(old('status_aktif', $user->status_aktif) === 'Aktif')>Aktif</option>
                        <option value="Tidak Aktif" @selected(old('status_aktif', $user->status_aktif) === 'Tidak Aktif')>Tidak Aktif</option>
                    </select>
                    @error('status_aktif')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="password_tampil" class="mb-1.5 block text-sm font-semibold">Password Tampil (opsional)</label>
                    <input id="password_tampil" name="password_tampil" type="password" maxlength="72" autocomplete="new-password" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">
                        @if ($user->getRawOriginal('password_tampil') !== null)
                            Sudah tersimpan dan tersedia di Kartu Peserta. Kosongkan untuk mempertahankannya.
                        @else
                            Isi dengan kata sandi login siswa untuk menampilkannya di kartu peserta.
                        @endif
                    </p>
                    @error('password_tampil')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="foto" class="mb-1.5 block text-sm font-semibold">Foto Peserta (opsional, untuk Kartu Peserta)</label>
                    @if ($user->foto_path)
                        <img src="{{ asset('storage/'.$user->foto_path) }}" alt="Foto {{ $user->nama }}" class="mb-3 h-24 w-20 rounded-lg border border-slate-200 object-cover">
                    @endif
                    @if ($user->foto_nama_file)
                        <p class="mb-2 break-words text-xs text-slate-600">Nama file dari Excel: {{ $user->foto_nama_file }}{{ $user->foto_path ? '' : ' (foto belum tersedia)' }}</p>
                    @endif
                    <input id="foto" name="foto" type="file" accept=".jpg,.jpeg,.png,.webp"
                        class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:font-semibold file:text-blue-700">
                    <p class="mt-1 text-xs text-slate-500">JPG, PNG, atau WebP; ukuran maksimal 2 MB. {{ $user->foto_path ? 'Pilih file baru untuk mengganti foto saat ini.' : '' }}</p>
                    @error('foto')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
        @else
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="nip" class="mb-1.5 block text-sm font-semibold">NIP / NIK / NUPTK</label>
                    <input id="nip" name="nip" value="{{ old('nip', $user->nip) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 font-mono text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('nip')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="level_akses" class="mb-1.5 block text-sm font-semibold">Level Akses</label>
                    <select id="level_akses" name="level_akses" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        <option value="Guru" @selected(old('level_akses', $user->level_akses) === 'Guru')>Guru</option>
                        <option value="Admin" @selected(old('level_akses', $user->level_akses) === 'Admin')>Admin</option>
                    </select>
                    @error('level_akses')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="nama" class="mb-1.5 block text-sm font-semibold">Nama Lengkap dan Gelar</label>
                    <input id="nama" name="nama" value="{{ old('nama', $user->nama) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('nama')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="username" class="mb-1.5 block text-sm font-semibold">Username</label>
                    <input id="username" name="username" value="{{ old('username', $user->username) }}" maxlength="255" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 font-mono text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('username')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-sm font-semibold">{{ $user->exists ? 'Kata Sandi Baru (opsional)' : 'Kata Sandi' }}</label>
                    <input id="password" name="password" type="password" @required(! $user->exists) autocomplete="new-password"
                        placeholder="{{ $user->exists ? 'Kosongkan jika tidak ingin mengganti' : 'Minimal 8 karakter' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
        @endif

        <div class="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <a href="{{ route('portal.master-data.pengguna.index', ['peran' => $peran]) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan {{ $siswa ? 'Siswa' : 'Guru' }}</button>
        </div>
    </form>
@endsection
