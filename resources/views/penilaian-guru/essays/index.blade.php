@extends('layouts.portal')

@section('title', 'Koreksi Esai')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <div class="mb-5">
        <h1 class="text-xl font-extrabold text-slate-900">Koreksi Esai</h1>
        <p class="mt-1 text-sm text-slate-500">Koreksi jawaban esai dari ujian yang sudah dikumpulkan untuk bank soal milik Anda.</p>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <div>
            <label for="filter-mapel" class="mb-1 block text-xs font-semibold text-slate-600">Mata Pelajaran</label>
            <select id="filter-mapel" name="mapel_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua mata pelajaran</option>
                @foreach ($subjects as $subject)
                    <option value="{{ $subject->id }}" @selected((string) $filters['mapel_id'] === (string) $subject->id)>{{ $subject->nama_mapel }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-kelas" class="mb-1 block text-xs font-semibold text-slate-600">Kelas</label>
            <select id="filter-kelas" name="kelas_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua kelas</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->id }}" @selected((string) $filters['kelas_id'] === (string) $class->id)>{{ $class->nama }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="per-halaman" class="mb-1 block text-xs font-semibold text-slate-600">Baris per halaman</label>
            <select id="per-halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([10, 25, 50, 100] as $count)
                    <option value="{{ $count }}" @selected($filters['per_halaman'] === $count)>{{ $count }}</option>
                @endforeach
            </select>
        </div>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
    </form>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Peserta</th>
                        <th class="px-4 py-3">Kelas & Mata Pelajaran</th>
                        <th class="px-4 py-3">Ujian Selesai</th>
                        <th class="px-4 py-3 text-center">Progres Koreksi</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($attempts as $attempt)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $attempt->siswa->nama }}</div>
                                <div class="mt-0.5 font-mono text-xs text-slate-500">{{ $attempt->siswa->no_peserta ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-800">{{ $attempt->siswa->kelas?->nama ?? '-' }}</div>
                                <div class="mt-0.5 text-xs text-slate-500">{{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }} · {{ $attempt->jadwal->jenisUjian->nama }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $attempt->selesai_pada?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td class="px-4 py-3 text-center">
                                @if ($attempt->pending_essay_count === 0)
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Selesai</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $attempt->essay_count - $attempt->pending_essay_count }}/{{ $attempt->essay_count }} dikoreksi</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('portal.teacher-grading.essays.show', $attempt) }}" class="inline-flex rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">Buka Koreksi</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">Belum ada ujian esai yang perlu atau sudah dikoreksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $attempts->links() }}</div>
@endsection
