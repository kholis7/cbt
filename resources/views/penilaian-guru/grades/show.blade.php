@extends('layouts.portal')

@section('title', 'Lembar Jawaban')

@section('content')
    <div class="mb-5">
        <a href="{{ $backUrl ?? route('portal.teacher-grading.grades.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">← Kembali ke Lihat Nilai</a>
        <h1 class="mt-2 text-xl font-extrabold text-slate-900">Lembar Jawaban Peserta</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $attempt->siswa->nama }} · {{ $attempt->siswa->no_peserta ?? '-' }} · {{ $attempt->siswa->kelas?->nama ?? '-' }}</p>
        <p class="text-sm text-slate-500">{{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }} · {{ $attempt->jadwal->jenisUjian->nama }}</p>
    </div>

    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Nilai non-esai</p>
            <p class="mt-1 font-mono text-xl font-bold">{{ $attempt->nilai_otomatis === null ? '-' : number_format((float) $attempt->nilai_otomatis, 2) }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Nilai esai</p>
            <p class="mt-1 font-mono text-xl font-bold">{{ $attempt->nilai_esai === null ? 'Belum lengkap' : number_format((float) $attempt->nilai_esai, 2) }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">Nilai akhir</p>
            <p class="mt-1 font-mono text-xl font-bold text-blue-700">{{ $attempt->nilai_akhir === null ? '-' : number_format((float) $attempt->nilai_akhir, 2) }}</p>
        </div>
    </div>

    <div class="space-y-3">
        @foreach ($questions as $index => $question)
            @php
                $answer = $answers->get($question->id);
                $response = $answer?->jawaban_json;
                $responseText = is_string($response) ? $response : (is_array($response) && $response !== [] ? json_encode($response, JSON_UNESCAPED_UNICODE) : '');
                $keyText = $question->kunci_jawaban_json === null ? '-' : json_encode($question->kunci_jawaban_json, JSON_UNESCAPED_UNICODE);
            @endphp
            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900">Soal {{ $index + 1 }} · {{ str_replace('_', ' ', $question->tipe_soal) }}</h2>
                    @if ($question->tipe_soal === 'ESAI')
                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">
                            {{ $answer?->skor_esai === null ? 'Belum dikoreksi' : 'Nilai '.number_format((float) $answer->skor_esai, 2).' / '.number_format((float) $question->bobot_poin, 2) }}
                        </span>
                    @elseif ($answer?->is_benar)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">✓ Benar</span>
                    @else
                        <span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-800">✕ Salah</span>
                    @endif
                </div>
                <div class="prose prose-sm max-w-none text-slate-800">@if (! empty($question->opsi_json['word_question']))
                        <x-word-question-content :parts="$question->opsi_json['word_question']" :bank-id="$question->bank_soal_id" />
                    @else
                        {!! $question->pertanyaan_html !!}
                    @endif</div>
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-slate-50 p-3">
                        <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Jawaban peserta</dt>
                        <dd class="mt-1 whitespace-pre-wrap text-slate-800">{{ $responseText !== '' ? $responseText : 'Tidak dijawab' }}</dd>
                    </div>
                    @if ($question->tipe_soal !== 'ESAI')
                        <div class="rounded-lg bg-emerald-50 p-3">
                            <dt class="text-xs font-bold uppercase tracking-wide text-emerald-800">Kunci jawaban</dt>
                            <dd class="mt-1 whitespace-pre-wrap text-slate-800">{{ $keyText }}</dd>
                        </div>
                    @elseif ($answer?->catatan_guru)
                        <div class="rounded-lg bg-blue-50 p-3">
                            <dt class="text-xs font-bold uppercase tracking-wide text-blue-800">Catatan guru</dt>
                            <dd class="mt-1 whitespace-pre-wrap text-slate-800">{{ $answer->catatan_guru }}</dd>
                        </div>
                    @endif
                </dl>
            </article>
        @endforeach
    </div>
@endsection
