@extends('layouts.portal')

@section('title', 'Sesi Login Siswa')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    <section id="sesi-login-siswa" class="mt-6 scroll-mt-20 rounded-xl border border-slate-200 bg-white p-4">
        <h2 class="text-lg font-bold text-slate-900">Sesi Login Siswa</h2>
        <p class="mt-1 text-sm text-slate-600">Siswa dengan sesi aktif tampil meskipun belum mulai ujian.</p>
        <form id="cari-sesi-login" method="GET" action="{{ route('portal.monitoring.students.index') }}" class="my-3 flex flex-wrap items-end gap-2">
            <label class="text-sm font-semibold">Cari siswa
                <input name="cari_login" value="{{ $cariLogin }}" placeholder="Nama, username, atau nomor peserta" class="block rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <button class="rounded-lg bg-blue-600 px-3 py-2 text-sm text-white">Cari</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr><th class="p-2">Siswa</th><th class="p-2">Kelas</th><th class="p-2">Status Login</th><th class="p-2">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($studentLogins as $student)
                        @php($activeLogin = $student->hasActiveLogin())
                        <tr>
                            <td class="p-2">{{ $student->nama }}<br><span class="text-slate-500">{{ $student->username }} &middot; {{ $student->no_peserta ?? '-' }}</span></td>
                            <td class="p-2">{{ $student->kelas?->nama ?? '-' }}</td>
                            <td class="p-2">{{ $activeLogin ? 'Login aktif' : 'Tidak ada sesi aktif' }}</td>
                            <td class="p-2">
                                @if ($activeLogin)
                                    <form action="{{ route('portal.monitoring.students.end-login', $student->id) }}" method="POST" onsubmit="return confirm('Akhiri sesi login siswa ini? Jawaban yang sudah tersimpan tetap ada.')">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-blue-300 px-2.5 py-1.5 text-xs font-semibold text-blue-700">Akhiri Sesi Login</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-3 text-slate-500">{{ $cariLogin === null ? 'Tidak ada sesi login siswa yang aktif.' : 'Siswa tidak ditemukan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($studentLogins->hasPages())
            <div class="mt-3">{{ $studentLogins->links() }}</div>
        @endif
    </section>
@endsection
