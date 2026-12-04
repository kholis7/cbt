<?php

namespace App\Services;

use App\Models\ButirSoal;
use App\Models\JawabanPeserta;
use App\Models\LogAktivitas;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenilaianService
{
    public function deadline(UjianPeserta $attempt): Carbon
    {
        return $attempt->jadwal->waktu_selesai->min(
            $attempt->mulai_pada->copy()->addMinutes($attempt->jadwal->lama_menit)
        );
    }

    public function finishAttempt(UjianPeserta $attempt): void
    {
        $attempt->update([
            'status' => 'Selesai',
            'selesai_pada' => now()->min($this->deadline($attempt))->max($attempt->mulai_pada),
            'fokus_hilang_pada' => null,
            'heartbeat_terakhir' => now(),
        ]);
        $this->finalizeAttempt($attempt);
    }

    public function finishPending(Builder $scope, ?string $actor = null): int
    {
        $count = 0;
        $candidates = (clone $scope)->whereNotNull('mulai_pada')->whereIn('status', ['Mengerjakan', 'Terkunci'])
            ->with('jadwal')->lazyById();

        foreach ($candidates as $candidate) {
            if ($actor === null && now()->lt($this->deadline($candidate))) {
                continue;
            }

            $count += DB::transaction(function () use ($candidate, $actor) {
                $attempt = UjianPeserta::query()->with(['jadwal', 'siswa'])->lockForUpdate()->find($candidate->id);
                if (! $attempt?->mulai_pada || $attempt->status === 'Selesai'
                    || ($actor === null && now()->lt($this->deadline($attempt)))) {
                    return 0;
                }

                $reason = $actor === null ? ' karena waktu habis' : ' melalui Selesai Semua';
                $message = 'Mengumpulkan jawaban ujian peserta '.$attempt->siswa->nama.$reason;
                $type = 'info';
                try {
                    $this->finishAttempt($attempt);
                } catch (ValidationException $error) {
                    // A missing question snapshot must not discard answers or block other participants.
                    $attempt->update(['nilai_otomatis' => null, 'nilai_esai' => null, 'nilai_akhir' => null]);
                    $message .= '. Nilai belum tersedia: '.$error->getMessage();
                    $type = 'warning';
                }

                LogAktivitas::query()->create(['aktor' => $actor ?? 'Sistem', 'aksi' => $message, 'tipe' => $type]);

                return 1;
            });
        }

        return $count;
    }

    public function finalizeAttempt(UjianPeserta $attempt): void
    {
        $attempt->loadMissing(['jadwal.bankSoal', 'jawaban']);
        $questions = $this->questionsForAttempt($attempt);
        $answers = $attempt->jawaban->keyBy('butir_soal_id');
        $weights = $this->typeWeights($attempt, $questions);
        $earnedPoints = [];
        $possiblePoints = [];
        $answerRows = [];
        $correctCount = 0;
        $wrongCount = 0;
        $now = now();

        foreach ($questions as $question) {
            $answer = $answers->get($question->id);
            $answerJson = $answer?->jawaban_json ?? [];
            $isFlagged = $answer?->is_ragu ?? false;
            $createdAt = $answer?->created_at ?? $now;
            $isCorrect = $question->tipe_soal === 'ESAI'
                ? null
                : $this->isCorrect($question, $answerJson);

            if ($question->tipe_soal !== 'ESAI') {
                $possiblePoints[$question->tipe_soal] = ($possiblePoints[$question->tipe_soal] ?? 0) + (float) $question->bobot_poin;

                if ($isCorrect) {
                    $correctCount++;
                    $earnedPoints[$question->tipe_soal] = ($earnedPoints[$question->tipe_soal] ?? 0) + (float) $question->bobot_poin;
                } else {
                    $wrongCount++;
                }
            }

            $answerRows[] = [
                'ujian_peserta_id' => $attempt->id,
                'butir_soal_id' => $question->id,
                'jawaban_json' => json_encode($answerJson, JSON_THROW_ON_ERROR),
                'is_ragu' => $isFlagged,
                'is_benar' => $isCorrect,
                'created_at' => $createdAt,
                'updated_at' => $now,
            ];
        }

        JawabanPeserta::query()->upsert(
            $answerRows,
            ['ujian_peserta_id', 'butir_soal_id'],
            ['is_benar', 'updated_at'],
        );

        $automaticScore = $this->weightedScore($earnedPoints, $possiblePoints, $weights);
        $hasEssay = $questions->contains(fn (ButirSoal $question) => $question->tipe_soal === 'ESAI');

        $attempt->update([
            'jumlah_benar' => $correctCount,
            'jumlah_salah' => $wrongCount,
            'nilai_otomatis' => $automaticScore,
            'nilai_esai' => null,
            'nilai_akhir' => $hasEssay ? null : $automaticScore,
        ]);
    }

    public function gradeEssayAnswers(UjianPeserta $attempt, array $scores, array $comments = []): void
    {
        if ($attempt->status !== 'Selesai') {
            throw ValidationException::withMessages([
                'ujian' => 'Esai hanya dapat dikoreksi setelah peserta menyelesaikan ujian.',
            ]);
        }

        $questions = $this->questionsForAttempt($attempt);
        $essayQuestions = $questions->where('tipe_soal', 'ESAI')->keyBy('id');
        if ($essayQuestions->isEmpty()) {
            throw ValidationException::withMessages([
                'scores' => 'Sesi ujian ini tidak memiliki soal esai.',
            ]);
        }

        foreach ($scores as $questionId => $score) {
            $question = $essayQuestions->get((int) $questionId);
            if (! $question) {
                throw ValidationException::withMessages([
                    "scores.{$questionId}" => 'Butir soal ini bukan esai dalam sesi ujian tersebut.',
                ]);
            }
            if (! is_numeric($score) || (float) $score < 0 || (float) $score > (float) $question->bobot_poin) {
                throw ValidationException::withMessages([
                    "scores.{$questionId}" => 'Nilai esai harus berada di antara 0 dan bobot poin soal.',
                ]);
            }

            $answer = $attempt->jawaban()->firstOrNew(['butir_soal_id' => $question->id]);
            if (! $answer->exists) {
                $answer->jawaban_json = [];
                $answer->is_ragu = false;
            }
            $answer->skor_esai = round((float) $score, 2);
            $answer->catatan_guru = $comments[$questionId] ?? null;
            $answer->save();
        }

        $this->recalculateEssayTotal($attempt, $questions);
    }

    private function recalculateEssayTotal(UjianPeserta $attempt, Collection $questions): void
    {
        $essayQuestions = $questions->where('tipe_soal', 'ESAI');
        $answers = $attempt->jawaban()->whereIn('butir_soal_id', $essayQuestions->pluck('id'))->get()->keyBy('butir_soal_id');
        $hasUngradedEssay = $essayQuestions->contains(function (ButirSoal $question) use ($answers) {
            return ! $answers->has($question->id) || $answers->get($question->id)->skor_esai === null;
        });

        if ($hasUngradedEssay) {
            $attempt->update(['nilai_esai' => null, 'nilai_akhir' => null]);

            return;
        }

        $earnedPoints = [];
        $possiblePoints = [];
        foreach ($essayQuestions as $question) {
            $possiblePoints['ESAI'] = ($possiblePoints['ESAI'] ?? 0) + (float) $question->bobot_poin;
            $earnedPoints['ESAI'] = ($earnedPoints['ESAI'] ?? 0) + (float) $answers->get($question->id)->skor_esai;
        }

        $weights = $this->typeWeights($attempt, $questions);
        $essayScore = $this->weightedScore($earnedPoints, $possiblePoints, $weights);
        $attempt->update([
            'nilai_esai' => $essayScore,
            'nilai_akhir' => (float) $attempt->nilai_otomatis + $essayScore,
        ]);
    }

    public function questionsForAttempt(UjianPeserta $attempt): Collection
    {
        $ids = $attempt->soal_terpilih_json;
        if (! is_array($ids) || $ids === []) {
            throw ValidationException::withMessages([
                'ujian' => 'Daftar soal sesi ini tidak tersedia sehingga penilaian tidak dapat dilakukan.',
            ]);
        }

        $questions = ButirSoal::query()
            ->where('bank_soal_id', $attempt->jadwal->bank_soal_id)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        if ($questions->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'ujian' => 'Bank soal berubah setelah ujian dimulai sehingga penilaian tidak dapat dilakukan.',
            ]);
        }

        return collect($ids)->map(fn (int $id) => $questions->get($id));
    }

    private function typeWeights(UjianPeserta $attempt, Collection $questions): array
    {
        $composition = $attempt->komposisi_nilai_json ?? $attempt->jadwal->bankSoal->komposisi_json;
        if (is_array($composition) && $composition !== []) {
            $weights = [];
            foreach (['PG', 'PG_KOMPLEKS', 'BENAR_SALAH', 'MENJODOHKAN', 'ISIAN_SINGKAT', 'ESAI'] as $type) {
                $weights[$type] = (float) ($composition[$type]['weight'] ?? 0);
            }

            return $weights;
        }

        $pointsByType = [];
        foreach ($questions as $question) {
            $pointsByType[$question->tipe_soal] = ($pointsByType[$question->tipe_soal] ?? 0) + (float) $question->bobot_poin;
        }
        $totalPoints = array_sum($pointsByType);

        return $totalPoints > 0
            ? array_map(fn (float $points) => $points / $totalPoints * 100, $pointsByType)
            : [];
    }

    private function weightedScore(array $earnedPoints, array $possiblePoints, array $weights): float
    {
        $score = 0.0;
        foreach ($possiblePoints as $type => $possible) {
            if ($possible > 0) {
                $score += (($earnedPoints[$type] ?? 0) / $possible) * ($weights[$type] ?? 0);
            }
        }

        return round($score, 2);
    }

    private function isCorrect(ButirSoal $question, mixed $answer): bool
    {
        $key = $question->kunci_jawaban_json;

        return match ($question->tipe_soal) {
            'PG' => $this->integerValue($answer) !== null
                && $this->integerValue($answer) === $this->integerValue($key),
            'PG_KOMPLEKS' => $this->listsMatch($this->normalizedIntegerSet($answer), $this->normalizedIntegerSet($key)),
            'BENAR_SALAH' => $this->listsMatch($this->normalizedBooleanList($answer), $this->normalizedBooleanList($key)),
            'MENJODOHKAN' => $this->listsMatch($this->normalizedIntegerList($answer), $this->normalizedIntegerList($key)),
            'ISIAN_SINGKAT' => is_string($answer)
                && is_string(data_get($key, 'jawaban'))
                && mb_strtolower(trim($answer)) === mb_strtolower(trim(data_get($key, 'jawaban'))),
            default => false,
        };
    }

    private function normalizedIntegerSet(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        $normalized = [];
        foreach ($value as $item) {
            $integer = $this->integerValue($item);
            if ($integer === null) {
                return null;
            }
            $normalized[] = $integer;
        }
        sort($normalized);

        return $normalized;
    }

    private function normalizedIntegerList(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        $normalized = [];
        foreach ($value as $item) {
            if ($item === null) {
                $normalized[] = null;

                continue;
            }
            $integer = $this->integerValue($item);
            if ($integer === null) {
                return null;
            }
            $normalized[] = $integer;
        }

        return $normalized;
    }

    private function normalizedBooleanList(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        $normalized = [];
        foreach ($value as $item) {
            if (in_array($item, [true, 1, '1'], true)) {
                $normalized[] = true;
            } elseif (in_array($item, [false, 0, '0'], true)) {
                $normalized[] = false;
            } else {
                return null;
            }
        }

        return $normalized;
    }

    private function integerValue(mixed $value): ?int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }

    private function listsMatch(?array $answer, ?array $key): bool
    {
        return $answer !== null && $key !== null && $answer === $key;
    }
}
