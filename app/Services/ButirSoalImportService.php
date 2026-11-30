<?php

namespace App\Services;

use App\Imports\ButirSoalImport;
use App\Imports\ButirSoalWorkbookImport;
use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\LogAktivitas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

class ButirSoalImportService
{
    private const MAX_ROWS = 500;

    private const MAX_REPORTED_ERRORS = 50;

    private const TIPE_SOAL = ['PG', 'PG_KOMPLEKS', 'BENAR_SALAH', 'MENJODOHKAN', 'ISIAN_SINGKAT', 'ESAI'];

    public const SHEETS = [
        'PG' => 'PG',
        'PG Kompleks' => 'PG_KOMPLEKS',
        'Benar Salah' => 'BENAR_SALAH',
        'Menjodohkan' => 'MENJODOHKAN',
        'Isian Singkat' => 'ISIAN_SINGKAT',
        'Esai' => 'ESAI',
    ];

    public function import(UploadedFile $file, BankSoal $bank, string $aktor, ?UploadedFile $zip = null): array
    {
        $import = new ButirSoalImport;
        try {
            if (strtolower($file->getClientOriginalExtension()) === 'xlsx') {
                $this->checkWorkbookSize($file->getPathname());
                $names = (new Xlsx)->listWorksheetNames($file->getPathname());
                $types = [];
                foreach ($names as $name) {
                    foreach (self::SHEETS as $title => $type) {
                        if (strcasecmp(trim($name), $title) === 0) {
                            $types[$name] = $type;
                        }
                    }
                }
                if ($types !== []) {
                    $import = new ButirSoalWorkbookImport($types);
                } elseif (count($names) !== 1) {
                    throw ValidationException::withMessages(['file' => 'Workbook harus memuat minimal satu sheet tipe soal dari template.']);
                }
            }
            Excel::import($import, $file);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Exception $error) {
            throw ValidationException::withMessages(['file' => 'File soal tidak dapat dibaca. Gunakan template XLSX atau CSV yang valid.']);
        }

        [$questions, $errors, $errorCount] = $this->validateRows($import->rows(), $bank);

        if ($errorCount > 0) {
            $reportedErrors = array_slice($errors, 0, self::MAX_REPORTED_ERRORS);
            if ($errorCount > self::MAX_REPORTED_ERRORS) {
                $reportedErrors[] = 'Masih ada '.($errorCount - self::MAX_REPORTED_ERRORS).' kesalahan lain yang tidak ditampilkan.';
            }

            throw ValidationException::withMessages(['file' => $reportedErrors]);
        }

        $stored = [];
        try {
            return DB::transaction(function () use ($questions, $bank, $aktor, $zip, &$stored) {
                $lockedBank = BankSoal::query()->lockForUpdate()->findOrFail($bank->id);
                if ($lockedBank->opsi_pg !== $bank->opsi_pg || $lockedBank->guru_id !== $bank->guru_id) {
                    throw ValidationException::withMessages(['file' => 'Pengaturan bank berubah. Ulangi impor.']);
                }
                $counts = ['baru' => 0, 'diperbarui' => 0, 'dilewati' => 0, 'media' => 0];
                foreach ($questions as $attributes) {
                    $number = $attributes['nomor_impor'] ?? null;
                    $record = $number === null ? null : $lockedBank->butirSoal()
                        ->where('tipe_soal', $attributes['tipe_soal'])->where('nomor_impor', $number)->lockForUpdate()->first();
                    if (! $record && $number !== null) {
                        $record = $this->linkIdenticalPriorImport($lockedBank, $attributes, $number);
                    }
                    if (! $record) {
                        $lockedBank->butirSoal()->create($attributes);
                        $counts['baru']++;

                        continue;
                    }
                    unset($attributes['bobot_poin']);
                    $record->fill($attributes);
                    if (! $record->isDirty()) {
                        $counts['dilewati']++;

                        continue;
                    }
                    if ($record->jawabanPeserta()->exists() || DB::table('ujian_peserta')->whereJsonContains('soal_terpilih_json', $record->id)->exists()) {
                        throw ValidationException::withMessages(['file' => "Soal {$record->tipe_soal} nomor {$number} sudah digunakan dalam ujian dan tidak dapat diperbarui."]);
                    }
                    $record->save();
                    $counts['diperbarui']++;
                }

                if ($zip) {
                    $counts['media'] = app(BankSoalMedia::class)->upload($lockedBank, $zip, $stored);
                }
                LogAktivitas::query()->create([
                    'aktor' => $aktor,
                    'aksi' => "Impor bank {$bank->kode_bank}: {$counts['baru']} baru, {$counts['diperbarui']} diperbarui, {$counts['dilewati']} dilewati, {$counts['media']} media baru",
                    'tipe' => 'success',
                ]);

                return $counts;
            });
        } catch (\Throwable $error) {
            Storage::disk('public')->delete($stored);
            throw $error;
        }
    }

    private function linkIdenticalPriorImport(BankSoal $bank, array $attributes, int $number): ?ButirSoal
    {
        // The earlier multi-sheet importer populated media_json, even for text-only rows.
        unset($attributes['nomor_impor'], $attributes['bobot_poin']);
        $matches = $bank->butirSoal()->whereNull('nomor_impor')->whereNotNull('media_json')
            ->where('is_draft', false)
            ->where('tipe_soal', $attributes['tipe_soal'])
            ->where('pertanyaan_html', $attributes['pertanyaan_html'])
            ->lockForUpdate()->get()
            ->filter(fn ($candidate) => ! (clone $candidate)->fill($attributes)->isDirty());
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['file' => "Soal {$attributes['tipe_soal']} nomor {$number} cocok dengan beberapa soal lama. Rapikan duplikat sebelum mengimpor ulang."]);
        }
        $record = $matches->first();
        $record?->update(['nomor_impor' => $number]);

        return $record;
    }

    private function checkWorkbookSize(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak dapat dibaca.']);
        }
        try {
            $size = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $size += $archive->statIndex($i)['size'] ?? 0;
                if ($size > 32 * 1024 * 1024) {
                    throw ValidationException::withMessages(['file' => 'Ukuran isi workbook melebihi 32 MB. Unggah media melalui ZIP terpisah.']);
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function validateRows(Collection $rows, BankSoal $bank): array
    {
        $questions = [];
        $errors = [];
        $errorCount = 0;
        $hasData = false;
        $seen = [];

        if ($rows->count() > self::MAX_ROWS) {
            return [[], ['File impor maksimal berisi '.self::MAX_ROWS.' baris soal.'], 1];
        }

        foreach ($rows as $index => $row) {
            $row = $row->toArray();
            if (! $this->hasValues($row)) {
                continue;
            }

            $hasData = true;
            $rowNumber = $index + 2;
            if (isset($row['_sheet'])) {
                try {
                    $question = $this->workbookQuestion($row, $bank->opsi_pg);
                    $key = $question['tipe_soal'].':'.$question['nomor_impor'];
                    if (isset($seen[$key])) {
                        throw new \InvalidArgumentException('No Soal duplikat untuk tipe ini.');
                    }
                    $seen[$key] = true;
                    $questions[] = $question;
                } catch (\InvalidArgumentException $error) {
                    $this->addError($errors, $errorCount, "Sheet {$row['_sheet']}, baris {$row['_line']}: ".$error->getMessage());
                }

                continue;
            }
            $type = strtoupper(trim((string) ($row['tipe'] ?? '')));
            $prompt = trim((string) ($row['pertanyaan'] ?? ''));
            $optionsRaw = trim((string) ($row['opsi'] ?? ''));
            $answerRaw = trim((string) ($row['jawaban'] ?? ''));
            $rubric = trim((string) ($row['rubrik'] ?? ''));

            $validator = Validator::make(
                [
                    'type' => $type,
                    'prompt' => $prompt,
                ],
                [
                    'type' => ['required', 'string', 'in:'.implode(',', self::TIPE_SOAL)],
                    'prompt' => ['required', 'string', 'max:20000'],
                ]
            );

            foreach ($validator->errors()->all() as $message) {
                $this->addError($errors, $errorCount, "Baris {$rowNumber}: {$message}");
            }

            if (! $validator->passes()) {
                continue;
            }

            try {
                $questions[] = $this->makeQuestion($type, $prompt, $optionsRaw, $answerRaw, $rubric, $bank->opsi_pg);
            } catch (\InvalidArgumentException $exception) {
                $this->addError($errors, $errorCount, "Baris {$rowNumber}: {$exception->getMessage()}");
            }
        }

        if (! $hasData) {
            $this->addError($errors, $errorCount, 'File Excel tidak berisi baris soal untuk diimpor.');
        }

        return [$questions, $errors, $errorCount];
    }

    private function workbookQuestion(array $row, int $optionCount): array
    {
        $cell = fn (string $key) => trim((string) ($row[$key] ?? ''));
        $type = $row['_type'];
        $number = filter_var($cell('no_soal'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($number === false) {
            throw new \InvalidArgumentException('No Soal wajib berupa bilangan bulat positif.');
        }
        $prompt = $cell('soal');
        $answer = $cell('jawaban');
        $rubric = $cell('rubrik');
        $media = array_values(array_filter([$cell('file1'), $cell('file2')], fn ($item) => $item !== ''));
        if (($prompt === '' && $media === []) || mb_strlen($prompt) > 20000) {
            throw new \InvalidArgumentException('Isi Soal atau file1/file2. Teks soal maksimal 20.000 karakter.');
        }

        $optionMedia = [];
        if (in_array($type, ['PG', 'PG_KOMPLEKS'], true)) {
            $options = [];
            foreach (range('a', 'e') as $index => $letter) {
                $text = $cell('pil'.$letter);
                $file = $cell('file'.$letter);
                if ($index >= $optionCount) {
                    if ($text !== '' || $file !== '') {
                        throw new \InvalidArgumentException("Bank ini hanya menggunakan {$optionCount} opsi.");
                    }

                    continue;
                }
                if ($text === '' && $file === '') {
                    throw new \InvalidArgumentException('Setiap pilihan wajib memiliki teks atau nama file.');
                }
                $options[] = ['teks' => $text];
                if ($file !== '') {
                    $optionMedia[$index] = $file;
                }
            }

            $letters = array_map('trim', explode('|', strtoupper($answer)));
            $allowed = array_slice(range('A', 'E'), 0, $optionCount);
            if (array_diff($letters, $allowed) || count(array_unique($letters)) !== count($letters)
                || ($type === 'PG' && count($letters) !== 1)) {
                throw new \InvalidArgumentException('Kunci PG berupa satu huruf. Untuk PG Kompleks, pisahkan huruf dengan |, misalnya A|C.');
            }
            $indexes = array_map(fn ($letter) => array_search($letter, $allowed, true), $letters);
            $attributes = [
                'tipe_soal' => $type,
                'pertanyaan_html' => e($prompt),
                'opsi_json' => ['options' => $options],
                'kunci_jawaban_json' => $type === 'PG' ? $indexes[0] : $indexes,
                'bobot_poin' => 1,
            ];
        } else {
            $items = [];
            $keys = [];
            if (in_array($type, ['BENAR_SALAH', 'MENJODOHKAN'], true)) {
                for ($i = 1; $i <= 5; $i++) {
                    $left = $cell(($type === 'BENAR_SALAH' ? 'pernyataan' : 'kiri').$i);
                    $right = $cell(($type === 'BENAR_SALAH' ? 'kunci' : 'kanan').$i);
                    if ($left === '' && $right === '') {
                        continue;
                    }
                    if ($left === '' || $right === '') {
                        throw new \InvalidArgumentException("Pasangan kolom nomor {$i} harus diisi lengkap.");
                    }
                    if ($type === 'BENAR_SALAH') {
                        $value = mb_strtolower($right);
                        if (! in_array($value, ['benar', 'salah', '1', '0'], true)) {
                            throw new \InvalidArgumentException('Kunci pernyataan harus Benar/Salah atau 1/0.');
                        }
                        $items[] = ['teks' => $left];
                        $keys[] = in_array($value, ['benar', '1'], true);
                    } else {
                        $items[] = $left;
                        $keys[] = $right;
                    }
                }
                if (count($items) < 2) {
                    throw new \InvalidArgumentException('Isi minimal dua pernyataan atau pasangan.');
                }
                $attributes = [
                    'tipe_soal' => $type,
                    'pertanyaan_html' => e($prompt),
                    'opsi_json' => $type === 'BENAR_SALAH' ? ['statements' => $items] : ['kiri' => $items, 'kanan' => $keys],
                    'kunci_jawaban_json' => $type === 'BENAR_SALAH' ? $keys : array_keys($items),
                    'bobot_poin' => 1,
                ];
            } else {
                $attributes = $this->makeQuestion($type, $prompt, '', $answer, $rubric, $optionCount);
            }
        }

        foreach (array_merge($media, $optionMedia) as $name) {
            if (! BankSoalMedia::validName($name)) {
                throw new \InvalidArgumentException('Gunakan nama file media yang didukung, tanpa alamat atau folder.');
            }
        }
        $attributes['media_json'] = ['soal' => $media, 'opsi' => $optionMedia];
        $attributes['nomor_impor'] = $number;

        return $attributes;
    }

    private function makeQuestion(
        string $type,
        string $prompt,
        string $optionsRaw,
        string $answerRaw,
        string $rubric,
        int $pgOptionCount,
    ): array {
        $options = null;
        $answerKey = null;
        $essayRubric = null;
        $optionItems = $optionsRaw === '' ? [] : array_map('trim', explode('|', $optionsRaw));

        if (in_array($type, ['PG', 'PG_KOMPLEKS'], true)) {
            if (count($optionItems) !== $pgOptionCount || in_array('', $optionItems, true)) {
                throw new \InvalidArgumentException("{$type} harus memiliki tepat {$pgOptionCount} opsi yang dipisahkan dengan |.");
            }

            $answerIndexes = array_map('trim', explode('|', $answerRaw));
            if ($answerRaw === '' || count(array_unique($answerIndexes)) !== count($answerIndexes)) {
                throw new \InvalidArgumentException('Kolom Jawaban wajib berisi indeks opsi yang valid, dimulai dari 0 dan dipisahkan dengan |.');
            }

            foreach ($answerIndexes as $answerIndex) {
                if (! ctype_digit($answerIndex) || (int) $answerIndex >= $pgOptionCount) {
                    throw new \InvalidArgumentException('Indeks kunci harus antara 0 sampai '.($pgOptionCount - 1).'.');
                }
            }

            if ($type === 'PG' && count($answerIndexes) !== 1) {
                throw new \InvalidArgumentException('PG menerima tepat satu indeks kunci jawaban.');
            }

            $answerKey = $type === 'PG' ? (int) $answerIndexes[0] : array_map('intval', $answerIndexes);
            $options = ['options' => array_map(fn (string $text) => ['teks' => $text, 'gambar_path' => null], $optionItems)];
        } elseif ($type === 'BENAR_SALAH') {
            $answers = array_map('trim', explode('|', $answerRaw));
            if (count($optionItems) < 2 || in_array('', $optionItems, true) || count($answers) !== count($optionItems)) {
                throw new \InvalidArgumentException('Benar/Salah memerlukan setidaknya 2 pernyataan di Opsi dan satu jawaban untuk tiap pernyataan.');
            }

            $normalizedAnswers = [];
            foreach ($answers as $answer) {
                $value = mb_strtolower($answer);
                if (! in_array($value, ['1', '0', 'true', 'false', 'benar', 'salah'], true)) {
                    throw new \InvalidArgumentException('Jawaban Benar/Salah harus berupa 1/0 atau Benar/Salah, dipisahkan dengan |.');
                }
                $normalizedAnswers[] = in_array($value, ['1', 'true', 'benar'], true);
            }

            $options = ['statements' => array_map(fn (string $text) => ['teks' => $text], $optionItems)];
            $answerKey = $normalizedAnswers;
        } elseif ($type === 'MENJODOHKAN') {
            $pairs = [];
            foreach ($optionItems as $item) {
                $pair = explode('=>', $item, 2);
                if (count($pair) !== 2 || trim($pair[0]) === '' || trim($pair[1]) === '') {
                    throw new \InvalidArgumentException('Menjodohkan memerlukan pasangan "kiri=>kanan" yang dipisahkan dengan |.');
                }
                $pairs[] = ['kiri' => trim($pair[0]), 'kanan' => trim($pair[1])];
            }

            if (count($pairs) < 2) {
                throw new \InvalidArgumentException('Menjodohkan memerlukan setidaknya 2 pasangan.');
            }

            $options = [
                'kiri' => array_column($pairs, 'kiri'),
                'kanan' => array_column($pairs, 'kanan'),
            ];
            $answerKey = array_keys($pairs);
        } elseif ($type === 'ISIAN_SINGKAT') {
            if ($answerRaw === '') {
                throw new \InvalidArgumentException('Kolom Jawaban wajib diisi untuk Isian Singkat.');
            }
            $answerKey = ['jawaban' => $answerRaw];
        } elseif ($type === 'ESAI') {
            if ($rubric === '') {
                throw new \InvalidArgumentException('Kolom Rubrik wajib diisi untuk soal Esai.');
            }
            $essayRubric = $rubric;
        }

        return [
            'tipe_soal' => $type,
            'pertanyaan_html' => e($prompt),
            'opsi_json' => $options,
            'kunci_jawaban_json' => $answerKey,
            'rubrik_esai' => $essayRubric,
            'bobot_poin' => 1,
        ];
    }

    private function hasValues(array $row): bool
    {
        foreach ($row as $key => $value) {
            if (in_array($key, ['_sheet', '_line', '_type', 'no_soal'], true)) {
                continue;
            }
            if (! blank($value)) {
                return true;
            }
        }

        return false;
    }

    private function addError(array &$errors, int &$errorCount, string $message): void
    {
        $errorCount++;
        if (count($errors) < self::MAX_REPORTED_ERRORS) {
            $errors[] = $message;
        }
    }
}
