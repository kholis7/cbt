@extends('layouts.portal')

@section('title', 'Leger Nilai')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900">Leger Nilai</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $class->nama }} @if ($examType) &middot; {{ $examType->nama }} @endif</p>
        </div>
        <a href="{{ route('portal.teacher-grading.ledger.export', ['kelas_id' => $class->id, 'jenis_ujian_id' => $examType?->id]) }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Unduh Excel (.xlsx)</a>
    </div>

    @if ($classes->count() > 1 || $examTypes->count() > 1)
        <form method="GET" action="{{ route('portal.teacher-grading.ledger.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
            @if ($classes->count() > 1)
                <div>
                    <label for="leger-kelas" class="mb-1 block text-xs font-semibold">Kelas Binaan</label>
                    <select id="leger-kelas" name="kelas_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @foreach ($classes as $option)
                            <option value="{{ $option->id }}" @selected($option->id === $class->id)>{{ $option->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if ($examTypes->count() > 1)
                <div>
                    <label for="leger-jenis" class="mb-1 block text-xs font-semibold">Jenis Ujian</label>
                    <select id="leger-jenis" name="jenis_ujian_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @foreach ($examTypes as $option)
                            <option value="{{ $option->id }}" @selected($option->id === $examType?->id)>{{ $option->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Terapkan</button>
        </form>
    @endif

    @if ($subjects->isEmpty())
        <p class="mb-3 text-sm text-slate-600">Belum ada jadwal ujian untuk kelas dan jenis ujian ini.</p>
    @endif
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full text-left text-sm" aria-label="Leger nilai {{ $class->nama }}">
            <thead class="bg-slate-50 text-slate-700">
                <tr>
                    <th scope="col" class="px-4 py-3">No. Peserta</th>
                    <th scope="col" class="px-4 py-3">Nama Siswa</th>
                    @foreach ($subjects as $subject)
                        <th scope="col" class="px-4 py-3 text-center">{{ $subject->kode_mapel }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($students as $student)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3">{{ $student->no_peserta ?? '-' }}</td>
                        <th scope="row" class="px-4 py-3 font-semibold">{{ $student->nama }}</th>
                        @foreach ($subjects as $subject)
                            <td class="px-4 py-3 text-center">{{ $scores[$student->id][$subject->id] ?? '-' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ $subjects->count() + 2 }}" class="px-4 py-6 text-center text-slate-500">Belum ada siswa di kelas ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($subjects->isNotEmpty())
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left text-sm" aria-label="Keterangan kode mata pelajaran">
                <thead class="bg-slate-50 text-slate-700">
                    <tr>
                        <th scope="col" class="px-4 py-3">Kode Mapel</th>
                        <th scope="col" class="px-4 py-3">Nama Mapel</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($subjects as $subject)
                        <tr>
                            <th scope="row" class="px-4 py-2 font-semibold">{{ $subject->kode_mapel }}</th>
                            <td class="px-4 py-2">{{ $subject->nama_mapel }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
