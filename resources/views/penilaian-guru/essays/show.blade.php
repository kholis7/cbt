@extends('layouts.portal')

@section('title', 'Koreksi Esai')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ $backUrl ?? route('portal.teacher-grading.essays.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">← Kembali</a>
            <h1 class="mt-2 text-xl font-extrabold text-slate-900">{{ $attempt->siswa->nama }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $attempt->siswa->no_peserta ?? '-' }} · {{ $attempt->siswa->kelas?->nama ?? '-' }} · {{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }} · {{ $attempt->jadwal->jenisUjian->nama }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-right">
            <p class="text-xs text-slate-500">Nilai non-esai</p>
            <p class="font-mono text-lg font-bold text-slate-900">{{ $attempt->nilai_otomatis === null ? '-' : number_format((float) $attempt->nilai_otomatis, 2) }}</p>
        </div>
    </div>

    <form method="POST" action="{{ $updateUrl ?? route('portal.teacher-grading.essays.update', $attempt) }}" class="space-y-4">
        @csrf
        @method('PUT')
        @foreach ($questions as $index => $question)
            @php
                $answer = $answers->get($question->id);
                $response = $answer?->jawaban_json;
                $responseText = is_string($response) ? $response : (is_array($response) && $response !== [] ? json_encode($response, JSON_UNESCAPED_UNICODE) : '');
            @endphp
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900">Esai {{ $index + 1 }} · Bobot maks. {{ number_format((float) $question->bobot_poin, 2) }}</h2>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $answer?->skor_esai === null ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                        {{ $answer?->skor_esai === null ? 'Belum dikoreksi' : 'Nilai tersimpan: '.number_format((float) $answer->skor_esai, 2) }}
                    </span>
                </div>
                <div class="prose prose-sm max-w-none text-slate-800">{!! $question->pertanyaan_html !!}</div>
                @if ($question->rubrik_esai)
                    <div class="mt-3 rounded-lg border border-blue-100 bg-blue-50 p-3 text-sm">
                        <p class="mb-1 text-xs font-bold uppercase tracking-wide text-blue-800">Rubrik penilaian</p>
                        <p class="whitespace-pre-line text-slate-700">{{ $question->rubrik_esai }}</p>
                    </div>
                @endif
                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <p class="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Jawaban peserta</p>
                    <p class="whitespace-pre-wrap text-sm text-slate-800">{{ $responseText !== '' ? $responseText : 'Peserta tidak mengisi jawaban esai.' }}</p>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-[180px_1fr]">
                    <div>
                        <label for="score-{{ $question->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Nilai (maks. {{ number_format((float) $question->bobot_poin, 2) }})</label>
                        <input id="score-{{ $question->id }}" name="scores[{{ $question->id }}]" type="number" min="0" max="{{ $question->bobot_poin }}" step="0.01"
                            value="{{ old('scores.'.$question->id, $answer?->skor_esai) }}" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @error('scores.'.$question->id)<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="comment-{{ $question->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Catatan guru (opsional)</label>
                        <textarea id="comment-{{ $question->id }}" name="comments[{{ $question->id }}]" rows="2" maxlength="2000"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('comments.'.$question->id, $answer?->catatan_guru) }}</textarea>
                    </div>
                </div>
            </article>
        @endforeach

        @if ($questions->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Tidak ada soal esai pada sesi ini.</div>
        @else
            <div class="flex justify-end">
                <button class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Simpan Koreksi Esai</button>
            </div>
        @endif
    </form>
@endsection
