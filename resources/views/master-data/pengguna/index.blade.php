@extends('layouts.portal')

@section('title', $peran === 'siswa' ? 'Data Siswa' : 'Data Guru')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @error('hapus')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    @php($siswa = $peran === 'siswa')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-lg font-bold">{{ $siswa ? 'Data Siswa' : 'Data Guru' }} ({{ number_format($pengguna->total()) }})</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $siswa ? 'Kelola peserta, kelas, sesi, ruang, akun, foto, dan status siswa.' : 'Kelola NIP/NIK/NUPTK, akun, dan level akses guru/admin.' }}
                </p>
            </div>
            <a href="{{ route('portal.master-data.pengguna.create', ['peran' => $peran]) }}" class="inline-flex justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
                Tambah {{ $siswa ? 'Siswa' : 'Guru' }}
            </a>
        </div>

        <form method="GET" action="{{ route('portal.master-data.pengguna.index', ['peran' => $peran]) }}" class="mt-5 flex flex-col gap-3 sm:flex-row">
            <label for="cari" class="sr-only">Cari {{ $siswa ? 'siswa' : 'guru' }}</label>
            <input id="cari" name="cari" type="search" value="{{ $cari }}"
                placeholder="{{ $siswa ? 'Cari No. Peserta, nama, kelas, jurusan, atau username' : 'Cari NIP/NIK/NUPTK, nama, atau username' }}"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            <label for="per_halaman" class="sr-only">Jumlah data per halaman</label>
            <select id="per_halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([10, 25, 50, 100] as $jumlah)
                    <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }} per halaman</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50">Terapkan</button>
        </form>
    </section>

    <section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    @if ($siswa)
                        <tr>
                            <th scope="col" class="px-3 py-3">No</th>
                            <th scope="col" class="px-3 py-3">No. Peserta</th>
                            <th scope="col" class="px-3 py-3">Nama</th>
                            <th scope="col" class="px-3 py-3">Kelas</th>
                            <th scope="col" class="px-3 py-3">Sesi</th>
                            <th scope="col" class="px-3 py-3">Ruang</th>
                            <th scope="col" class="px-3 py-3">Username</th>
                            <th scope="col" class="px-3 py-3">Password Tampil</th>
                            <th scope="col" class="px-3 py-3">Foto Peserta</th>
                            <th scope="col" class="px-3 py-3">Server</th>
                            <th scope="col" class="px-3 py-3">Status</th>
                            <th scope="col" class="px-3 py-3">Opsi</th>
                        </tr>
                    @else
                        <tr>
                            <th scope="col" class="px-4 py-3">No</th>
                            <th scope="col" class="px-4 py-3">NIP / NIK / NUPTK</th>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">Username</th>
                            <th scope="col" class="px-4 py-3">Level</th>
                            <th scope="col" class="px-4 py-3">Opsi</th>
                        </tr>
                    @endif
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($pengguna as $user)
                        <tr>
                            <td class="px-3 py-3 text-slate-500">{{ $pengguna->firstItem() + $loop->index }}</td>
                            @if ($siswa)
                                <td class="whitespace-nowrap px-3 py-3 font-mono text-xs font-semibold">{{ $user->no_peserta }}</td>
                                <td class="px-3 py-3 font-semibold">{{ $user->nama }}</td>
                                <td class="px-3 py-3">{{ $user->kelas?->nama ?? '-' }}</td>
                                <td class="px-3 py-3">{{ $user->sesi?->nama_sesi ?? '-' }}</td>
                                <td class="px-3 py-3">{{ $user->ruangan?->nama_ruang ?? '-' }}</td>
                                <td class="px-3 py-3 font-mono text-xs">{{ $user->username }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-mono text-xs text-slate-700">{{ $user->password_tampil ?? 'Belum diisi' }}</td>
                                <td class="px-3 py-3">
                                    @if ($user->foto_path)
                                        <img src="{{ asset('storage/'.$user->foto_path) }}" alt="Foto {{ $user->nama }}" class="h-10 w-8 rounded object-cover" loading="lazy">
                                    @elseif (! $user->foto_nama_file)
                                        —
                                    @endif
                                    @if ($user->foto_nama_file)
                                        <span class="block break-words text-xs text-slate-600">{{ $user->foto_nama_file }}</span>
                                        @unless ($user->foto_path)
                                            <span class="block text-xs text-amber-800">Foto belum tersedia</span>
                                        @endunless
                                    @endif
                                </td>
                                <td class="px-3 py-3 font-mono text-xs">{{ $user->id_server ?: '-' }}</td>
                                <td class="px-3 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->status_aktif === 'Aktif' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $user->status_aktif }}</span>
                                </td>
                            @else
                                <td class="px-4 py-3 font-mono text-xs">{{ $user->nip }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $user->nama }}</td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $user->username }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->level_akses === 'Admin' ? 'bg-amber-50 text-amber-800' : 'bg-blue-50 text-blue-700' }}">{{ $user->level_akses }}</span>
                                </td>
                            @endif
                            <td class="whitespace-nowrap px-3 py-3">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('portal.master-data.pengguna.edit', ['peran' => $peran, 'user' => $user->id]) }}" class="font-semibold text-blue-700 hover:underline">Edit</a>
                                    @if (! $siswa && $user->peran === 'guru' && $user->hasActiveLogin())
                                        <form action="{{ route('portal.master-data.pengguna.end-login', ['peran' => $peran, 'user' => $user->id]) }}" method="POST" onsubmit="return confirm('Akhiri sesi login guru ini?')">
                                            @csrf
                                            <button type="submit" class="font-semibold text-blue-700 hover:underline">Akhiri Sesi Login</button>
                                        </form>
                                    @endif
                                    <form action="{{ route('portal.master-data.pengguna.destroy', ['peran' => $peran, 'user' => $user->id]) }}" method="POST" onsubmit="return confirm('{{ $siswa ? 'Hapus siswa ini secara permanen, termasuk pendaftaran, jawaban, dan nilai ujiannya?' : 'Hapus data guru ini?' }}')">
                                        @csrf
                                        @method('DELETE')
                                        @if ($siswa)
                                            <input type="hidden" name="hapus_riwayat" value="1">
                                        @endif
                                        <button type="submit" class="font-semibold text-red-700 hover:underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $siswa ? 12 : 6 }}" class="px-4 py-12 text-center text-slate-500">Belum ada data {{ $siswa ? 'siswa' : 'guru' }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $pengguna->links() }}</div>
    </section>
@endsection
