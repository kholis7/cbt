<?php

namespace App\Services;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\JadwalUjian;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class UjianSiswaService
{
    private const QUESTION_TYPES = [
        'PG',
        'PG_KOMPLEKS',
        'BENAR_SALAH',
        'MENJODOHKAN',
        'ISIAN_SINGKAT',
        'ESAI',
    ];

    public function selectQuestions(JadwalUjian $schedule, int $participantId): Collection
    {
        $selected = $this->questionsFromBank(
            $schedule->bankSoal()->firstOrFail(),
            $participantId,
            (bool) $schedule->acak_soal,
        );

        return $this->orderedForAttempt($selected, $participantId, $schedule->acak_soal)->values();
    }

    public function banksWithReadiness(Builder $banks, bool $ready): LazyCollection
    {
        return (clone $banks)
            ->select(['id', 'status_aktif', 'komposisi_json'])
            ->with(['butirSoal' => fn ($query) => $query->where('is_draft', false)
                ->select(['id', 'bank_soal_id', 'tipe_soal', 'media_json', 'opsi_json'])])
            ->lazyById(100)
            ->filter(fn (BankSoal $bank) => ($bank->status_aktif && $this->bankIsReady($bank)) === $ready);
    }

    public function bankIsReady(BankSoal $bank): bool
    {
        return $this->bankReadinessIssues($bank) === [];
    }

    public function bankReadinessIssues(BankSoal $bank): array
    {
        $issues = $bank->status_aktif ? [] : ['Bank soal belum aktif. Buka Edit Bank Soal dan aktifkan statusnya.'];

        try {
            $this->questionsFromBank($bank);
        } catch (ValidationException $error) {
            $issues = array_merge($issues, $error->errors()['jadwal']);
        }

        return $issues;
    }

    private function questionsFromBank(BankSoal $bank, ?int $participantId = null, bool $shuffle = false): Collection
    {
        $bank->loadMissing(['butirSoal' => fn ($query) => $query->where('is_draft', false)]);
        $availableByType = $bank->butirSoal->sortBy('id')->groupBy('tipe_soal');
        $composition = $bank->komposisi_json;
        $selected = collect();
        $issues = [];

        if (! is_array($composition) || $composition === []) {
            foreach ($availableByType as $questions) {
                $selected = $selected->concat($questions);
            }
        } else {
            foreach (self::QUESTION_TYPES as $type) {
                $shown = (int) ($composition[$type]['shown'] ?? 0);
                if ($shown === 0) {
                    continue;
                }

                $questions = $availableByType->get($type, collect());
                if ($questions->count() < $shown) {
                    if ($participantId !== null) {
                        throw ValidationException::withMessages([
                            'jadwal' => "Bank soal belum memiliki {$shown} butir {$type} yang dikonfigurasi untuk ditampilkan.",
                        ]);
                    }

                    $available = $questions->count();
                    $issues[] = str_replace('_', ' ', $type).": {$available} soal valid tersedia, tetapi Jumlah Tampil disetel {$shown}. Lengkapi draf, tambah soal, atau kurangi Jumlah Tampil di Edit Bank Soal.";
                }

                $selected = $selected->concat(
                    $participantId === null
                        ? $questions
                        : $this->orderedForAttempt($questions, $participantId, $shuffle)->take($shown)
                );
            }
        }

        if ($selected->isEmpty() && $issues === []) {
            $issues[] = match (true) {
                $participantId !== null => 'Bank soal belum memiliki butir soal yang dikonfigurasi untuk ditampilkan.',
                $availableByType->isEmpty() => 'Belum ada butir soal valid. Tambahkan soal atau lengkapi draf yang masih tersimpan.',
                default => 'Jumlah Tampil untuk semua tipe masih 0. Atur Jumlah Tampil dan bobot tipe soal di Edit Bank Soal.',
            };
        }

        $mediaNames = $selected->flatMap(fn (ButirSoal $question) => array_merge(
            $question->media_json['soal'] ?? [],
            $question->media_json['opsi'] ?? [],
        ))->unique();
        $wordImageNames = $selected->flatMap(function (ButirSoal $question) {
            $options = $question->opsi_json ?? [];
            $parts = collect($options['options'] ?? [])->pluck('word_content')->filter()
                ->prepend($options['word_question'] ?? [])->collapse();

            return $parts->where(0, 'image')->pluck(1);
        });
        foreach ($mediaNames->concat($wordImageNames)->unique() as $name) {
            if (! (BankSoalMedia::resolve($bank->id, $name)['url'] ?? null)) {
                $issues[] = $participantId === null
                    ? "Media {$name} belum tersedia. Unggah ZIP media dengan nama berkas yang sama melalui Tambah Soal."
                    : 'Media soal belum lengkap. Hubungi proktor sebelum memulai ujian.';
                if ($participantId !== null) {
                    break;
                }
            }
        }

        if ($issues !== []) {
            throw ValidationException::withMessages(['jadwal' => $issues]);
        }

        return $selected;
    }

    public function questionsForAttempt(UjianPeserta $participant): Collection
    {
        $ids = $participant->soal_terpilih_json;
        if (! is_array($ids) || $ids === []) {
            throw ValidationException::withMessages([
                'ujian' => 'Daftar soal sesi ini tidak tersedia. Hubungi Proktor sebelum melanjutkan.',
            ]);
        }

        $questions = ButirSoal::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        if ($questions->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'ujian' => 'Bank soal berubah setelah ujian dimulai. Hubungi Proktor untuk bantuan.',
            ]);
        }

        return collect($ids)->map(fn (int $id) => $questions->get($id));
    }

    public function publicQuestion(ButirSoal $question, JadwalUjian $schedule, int $participantId): array
    {
        $options = data_get($question->opsi_json, 'options', []);
        $publicOptions = collect($options)->values()->map(function (array $option, int $index) use ($question) {
            return [
                'index' => $index,
                'teks' => $option['teks'] ?? '',
                'word_content' => $option['word_content'] ?? [],
                'gambar_url' => $this->publicUrl($option['gambar_path'] ?? null),
                'media' => BankSoalMedia::resolve($question->bank_soal_id, $question->media_json['opsi'][$index] ?? null),
            ];
        });

        if ($schedule->acak_opsi && in_array($question->tipe_soal, ['PG', 'PG_KOMPLEKS'], true)) {
            $publicOptions = $publicOptions
                ->sortBy(fn (array $option) => hash('sha256', $participantId.':'.$question->id.':'.$option['index']))
                ->values();
        }

        $data = [
            'id' => $question->id,
            'tipe_soal' => $question->tipe_soal,
            'pertanyaan_html' => $question->pertanyaan_html,
            'gambar_url' => $this->publicUrl($question->gambar_soal_path),
            'media' => array_map(
                fn ($name) => BankSoalMedia::resolve($question->bank_soal_id, $name),
                $question->media_json['soal'] ?? [],
            ),
            'bobot_poin' => $question->bobot_poin,
        ];

        if (in_array($question->tipe_soal, ['PG', 'PG_KOMPLEKS'], true)) {
            $data['opsi'] = $publicOptions->all();
        } elseif ($question->tipe_soal === 'BENAR_SALAH') {
            $data['pernyataan'] = array_map(
                fn ($statement) => ['teks' => is_array($statement) ? ($statement['teks'] ?? '') : (string) $statement],
                data_get($question->opsi_json, 'statements', []),
            );
        } elseif ($question->tipe_soal === 'MENJODOHKAN') {
            $data['kiri'] = data_get($question->opsi_json, 'kiri', []);
            $data['kanan'] = $this->orderedPairs(data_get($question->opsi_json, 'kanan', []), $schedule, $question, $participantId);
        }

        return $data;
    }

    public function normalizeAnswer(ButirSoal $question, mixed $answer): mixed
    {
        if ($answer === null || $answer === '') {
            return null;
        }

        if (in_array($question->tipe_soal, ['PG', 'PG_KOMPLEKS'], true)) {
            $options = data_get($question->opsi_json, 'options', []);
            if ($question->tipe_soal === 'PG') {
                if (! $this->isInteger($answer) || (int) $answer < 0 || (int) $answer >= count($options)) {
                    $this->invalidAnswer();
                }

                return (int) $answer;
            }

            if (! is_array($answer)) {
                $this->invalidAnswer();
            }
            $selected = [];
            foreach ($answer as $value) {
                if (! $this->isInteger($value) || (int) $value < 0 || (int) $value >= count($options)) {
                    $this->invalidAnswer();
                }
                $selected[] = (int) $value;
            }
            if (count($selected) !== count(array_unique($selected))) {
                $this->invalidAnswer();
            }

            sort($selected);

            return $selected ?: null;
        }

        if ($question->tipe_soal === 'BENAR_SALAH') {
            $statements = data_get($question->opsi_json, 'statements', []);
            if (! is_array($answer) || count($answer) > count($statements)) {
                $this->invalidAnswer();
            }
            $normalized = array_fill(0, count($statements), null);
            foreach ($answer as $index => $value) {
                if (! $this->isInteger($index) || ! array_key_exists((int) $index, $statements)) {
                    $this->invalidAnswer();
                }
                if ($value === null || $value === '') {
                    continue;
                }
                if (! in_array($value, [true, false, 1, 0, '1', '0'], true)) {
                    $this->invalidAnswer();
                }
                $normalized[(int) $index] = in_array($value, [true, 1, '1'], true);
            }

            return count(array_filter($normalized, fn ($value) => $value !== null)) > 0 ? $normalized : null;
        }

        if ($question->tipe_soal === 'MENJODOHKAN') {
            $left = data_get($question->opsi_json, 'kiri', []);
            $right = data_get($question->opsi_json, 'kanan', []);
            if (! is_array($answer) || count($answer) > count($left)) {
                $this->invalidAnswer();
            }
            $normalized = array_fill(0, count($left), null);
            foreach ($answer as $index => $value) {
                if (! $this->isInteger($index) || ! array_key_exists((int) $index, $left)) {
                    $this->invalidAnswer();
                }
                if ($value === null || $value === '') {
                    continue;
                }
                if (! $this->isInteger($value) || (int) $value < 0 || (int) $value >= count($right)) {
                    $this->invalidAnswer();
                }
                $normalized[(int) $index] = (int) $value;
            }

            return count(array_filter($normalized, fn ($value) => $value !== null)) > 0 ? $normalized : null;
        }

        if (in_array($question->tipe_soal, ['ISIAN_SINGKAT', 'ESAI'], true)) {
            $max = $question->tipe_soal === 'ESAI' ? 10000 : 2000;
            if (! is_string($answer) || mb_strlen($answer) > $max) {
                $this->invalidAnswer();
            }

            return trim($answer) === '' ? null : $answer;
        }

        $this->invalidAnswer();
    }

    private function orderedForAttempt(Collection $questions, int $participantId, bool $randomize): Collection
    {
        if (! $randomize) {
            return $questions->sortBy('id')->values();
        }

        return $questions
            ->sortBy(fn (ButirSoal $question) => hash('sha256', $participantId.':'.$question->id))
            ->values();
    }

    private function orderedPairs(array $values, JadwalUjian $schedule, ButirSoal $question, int $participantId): array
    {
        $pairs = collect($values)->values()->map(fn ($value, $index) => [
            'index' => $index,
            'teks' => $value,
        ]);

        if ($schedule->acak_opsi) {
            $pairs = $pairs
                ->sortBy(fn (array $pair) => hash('sha256', $participantId.':'.$question->id.':'.$pair['index']))
                ->values();
        }

        return $pairs->all();
    }

    private function publicUrl(?string $path): ?string
    {
        return $path ? asset('storage/'.$path) : null;
    }

    private function isInteger(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }

    private function invalidAnswer(): never
    {
        throw ValidationException::withMessages([
            'jawaban' => 'Format jawaban tidak sesuai dengan tipe soal.',
        ]);
    }
}
