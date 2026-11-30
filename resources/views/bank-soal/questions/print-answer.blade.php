@php
    $key = $question->kunci_jawaban_json;
    $answer = match ($question->tipe_soal) {
        'PG', 'PG_KOMPLEKS' => $key === null ? null : collect((array) $key)->map(fn ($index) => chr(65 + (int) $index))->join(', '),
        'BENAR_SALAH' => collect((array) $key)->values()->map(fn ($value, $index) => ($index + 1).'. '.($value ? 'Benar' : 'Salah'))->join('; '),
        'MENJODOHKAN' => collect((array) $key)->map(fn ($right, $left) => ($options['kiri'][$left] ?? '—').' → '.($options['kanan'][$right] ?? '—'))->join('; '),
        'ISIAN_SINGKAT' => $key['jawaban'] ?? null,
        'ESAI' => $question->rubrik_esai,
        default => null,
    };
@endphp
<p class="question-key mt-2 text-sm"><strong>{{ $question->tipe_soal === 'ESAI' ? 'Rubrik Penilaian' : 'Kunci Jawaban' }} :</strong> <span class="whitespace-pre-line">{{ $answer ?: '—' }}</span></p>
