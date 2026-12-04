@extends('layouts.portal')

@section('title', 'Sesi Login Siswa')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    <section id="sesi-login-siswa" class="mt-6 scroll-mt-20 rounded-xl border border-slate-200 bg-white p-4">
        <h2 class="text-lg font-bold text-slate-900">Sesi Login Siswa</h2>
        <p class="mt-1 text-sm text-slate-600">{{ $activeCount }} sesi login aktif sesuai filter.</p>
        @error('selected_students')
            <p role="alert" class="mt-2 text-sm text-red-700">Pilih minimal satu siswa dengan sesi aktif.</p>
        @enderror
        @error('konfirmasi')
            <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>
        @enderror
        <div class="my-3 flex flex-wrap items-end justify-between gap-3">
            <form id="cari-sesi-login" method="GET" action="{{ route('portal.monitoring.students.index') }}" class="flex flex-wrap items-end gap-2">
                <label class="text-sm font-semibold">Kelas
                    <select name="kelas_id" class="block rounded-lg border border-slate-300 px-3 py-2 font-normal">
                        <option value="">Semua kelas</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected((int) ($filters['kelas_id'] ?? 0) === $class->id)>{{ $class->nama }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-semibold">Cari siswa
                    <input name="cari_login" value="{{ $filters['cari_login'] ?? '' }}" placeholder="Nama, username, atau nomor peserta" class="block w-64 max-w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                </label>
                <button class="rounded-lg bg-blue-600 px-3 py-2 text-sm text-white">Cari</button>
            </form>
            @if ($activeCount > 0)
                <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
                    <form method="POST" action="{{ route('portal.monitoring.students.end-all') }}" onsubmit="return confirm('Akhiri {{ $activeCount }} sesi login aktif dari semua halaman sesuai filter saat ini? Siswa yang sedang ujian harus masuk kembali. Jawaban tersimpan tetap ada.')">
                        @csrf
                        <input type="hidden" name="konfirmasi" value="1">
                        @foreach ($filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <button type="submit" class="rounded-lg bg-red-600 whitespace-nowrap px-3 py-2 text-sm font-semibold text-white">Akhiri Semua Sesi ({{ $activeCount }})</button>
                    </form>
                    <form id="akhiri-sesi-terpilih" method="POST" action="{{ route('portal.monitoring.students.end-selected') }}" onsubmit="return confirm('Akhiri sesi login siswa yang dicentang? Jawaban tersimpan tetap ada.')">
                        @csrf
                        @foreach ($filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <button type="submit" class="rounded-lg border border-red-200 whitespace-nowrap px-3 py-2 text-sm font-semibold text-red-700">Akhiri Sesi Terpilih</button>
                    </form>
                </div>
            @endif
        </div>
        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr><th class="p-2">No.</th><th class="p-2"><span class="sr-only">Pilih siswa</span></th><th class="p-2">Nama Siswa</th><th class="p-2">No. Peserta</th><th class="p-2">Kelas</th><th class="p-2">Status Login</th><th class="p-2">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($studentLogins as $student)
                        @php($activeLogin = $student->hasActiveLogin())
                        <tr>
                            <td class="p-2">{{ $studentLogins->firstItem() + $loop->index }}</td>
                            <td class="p-2">
                                @if ($activeLogin)
                                    <input type="checkbox" form="akhiri-sesi-terpilih" name="selected_students[]" value="{{ $student->id }}" aria-label="Pilih {{ $student->nama }}">
                                @endif
                            </td>
                            <td class="p-2">{{ $student->nama }}</td>
                            <td class="p-2">{{ $student->no_peserta ?? '-' }}</td>
                            <td class="p-2">{{ $student->kelas?->nama ?? '-' }}</td>
                            <td class="p-2">{{ $activeLogin ? 'Login aktif' : 'Tidak ada sesi aktif' }}</td>
                            <td class="p-2">
                                @if ($activeLogin)
                                    <form action="{{ route('portal.monitoring.students.end-login', $student->id) }}" method="POST" onsubmit="return confirm('Akhiri sesi login siswa ini? Jawaban yang sudah tersimpan tetap ada.')">
                                        @csrf
                                        @foreach ($filters as $name => $value)
                                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                        @endforeach
                                        <button type="submit" class="rounded-md border border-blue-300 px-2.5 py-1.5 text-xs font-semibold text-blue-700">Akhiri Sesi Login</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-3 text-slate-500">Siswa tidak ditemukan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($studentLogins->hasPages())
            <div class="mt-3">{{ $studentLogins->links() }}</div>
        @endif
    </section>
@endsection
