<?php

namespace App\Http\Controllers;

use App\Exports\ButirSoalTemplateExport;
use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\IdentitasSekolah;
use App\Models\JawabanPeserta;
use App\Models\JenisUjian;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\UjianPeserta;
use App\Services\BankSoalMedia;
use App\Services\ButirSoalImportService;
use App\Services\WordQuestionImport;
use DOMDocument;
use DOMNode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Throwable;

class ButirSoalController extends Controller
{
    private const TIPE_SOAL = [
        'PG' => 'Pilihan Ganda',
        'PG_KOMPLEKS' => 'PG Kompleks',
        'BENAR_SALAH' => 'Benar / Salah',
        'MENJODOHKAN' => 'Menjodohkan',
        'ISIAN_SINGKAT' => 'Isian Singkat',
        'ESAI' => 'Esai / Uraian',
    ];

    private const TAG_HTML_DIIZINKAN = [
        'p', 'br', 'div', 'strong', 'b', 'em', 'i', 'u', 'ol', 'ul', 'li', 'sup', 'sub', 'pre', 'code',
    ];

    private const TAG_HTML_HAPUS_BESERTA_ISINYA = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template',
    ];

    public function index(Request $request, int $bankSoal): View
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)
            ->with(['mataPelajaran', 'guru', 'kelas.level', 'kelas.kejuruan', 'kejuruan'])
            ->withCount('butirSoal')
            ->firstOrFail();
        $typeOrder = array_keys(self::TIPE_SOAL);
        $typeOrderSql = implode(' ', array_map(fn (int $position) => 'WHEN ? THEN '.$position, array_keys($typeOrder)));
        $printMode = $request->boolean('cetak');
        $presentTypes = $bank->butirSoal()->when($printMode, fn ($query) => $query->where('is_draft', false))->distinct()->pluck('tipe_soal');
        $typeSections = array_flip(array_values(array_filter($typeOrder, fn ($type) => $presentTypes->contains($type))));
        $questions = $bank->butirSoal()
            ->when($printMode, fn ($query) => $query->where('is_draft', false))
            ->withCount('jawabanPeserta')
            ->orderByRaw("CASE tipe_soal {$typeOrderSql} ELSE 999 END", $typeOrder)
            ->orderBy('id')
            ->paginate($printMode ? max(1, $bank->butir_soal_count) : 15, page: $printMode ? 1 : null)
            ->withQueryString();

        return view('bank-soal.questions.index', [
            'bank' => $bank,
            'questions' => $questions,
            'tipeSoal' => self::TIPE_SOAL,
            'typeSections' => $typeSections,
            'identity' => IdentitasSekolah::query()->first(),
            'examType' => JenisUjian::query()->where('status_aktif', true)->first(),
            'printMode' => $printMode,
            'printWithAnswers' => $printMode && $request->boolean('jawaban'),
            'hasPrintableQuestions' => $printMode ? $questions->isNotEmpty() : $bank->butirSoal()->where('is_draft', false)->exists(),
        ]);
    }

    public function create(Request $request, int $bankSoal): View
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();

        return $this->formView($bank, new ButirSoal([
            'tipe_soal' => 'PG',
            'bobot_poin' => 1,
        ]));
    }

    public function template(Request $request, int $bankSoal)
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();

        return Excel::download(
            new ButirSoalTemplateExport,
            'template-soal-'.$bank->kode_bank.'.xlsx'
        );
    }

    public function import(Request $request, int $bankSoal, ButirSoalImportService $importService): RedirectResponse
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'mimes:xlsx,csv', 'max:10240'],
            'media_zip' => ['nullable', 'file', 'extensions:zip', 'mimes:zip', 'max:51200'],
        ]);
        if (isset($validated['media_zip']) && strtolower($validated['file']->getClientOriginalExtension()) !== 'xlsx') {
            throw ValidationException::withMessages(['file' => 'Lampirkan workbook Excel (.xlsx) bersama ZIP media.']);
        }
        $counts = $importService->import($validated['file'], $bank, $request->user()->nama, $validated['media_zip'] ?? null);

        return redirect()
            ->route('portal.question-banks.questions.index', $bank->id)
            ->with('status', "Impor selesai: {$counts['baru']} soal baru, {$counts['diperbarui']} diperbarui, {$counts['dilewati']} dilewati, {$counts['media']} media baru.");
    }

    public function wordTemplate(Request $request, int $bankSoal)
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $document = new \PhpOffice\PhpWord\PhpWord;
        $document->addNumberingStyle('nomor-soal', [
            'type' => 'singleLevel',
            'levels' => [['format' => 'decimal', 'text' => '%1', 'start' => 1, 'left' => 360, 'hanging' => 0]],
        ]);
        $page = $document->addSection();
        $page->addText('Template Impor Soal Pilihan Ganda', ['bold' => true, 'size' => 15]);
        $page->addText('Salin seluruh tabel untuk soal berikutnya. Nomor memakai daftar otomatis Word. Pertahankan label di kolom kiri.');
        $page->addText('Tulis teks atau gunakan Insert > Equation. Sisipkan PNG/JPEG dengan posisi Sejajar dengan Teks. Potong gambar sebelum dimasukkan ke Word.');
        $page->addText('Isi setiap opsi dan masukkan satu huruf pada baris Kunci. Unggah kembali sebagai .docx.');
        $table = $page->addTable(['borderSize' => 4, 'cellMargin' => 100]);
        $table->addRow();
        $table->addCell(1900)->addText('Nomor Soal', ['bold' => true]);
        $table->addCell(6900)->addListItem("\u{00A0}", 0, null, 'nomor-soal');
        foreach (WordQuestionImport::fields($bank->opsi_pg) as $label) {
            $table->addRow();
            $table->addCell(1900)->addText($label, ['bold' => true]);
            $table->addCell(6900)->addText('');
        }

        return response()->streamDownload(
            fn () => \PhpOffice\PhpWord\IOFactory::createWriter($document, 'Word2007')->save('php://output'),
            'template-soal-pg.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    public function wordPreview(Request $request, int $bankSoal, WordQuestionImport $importer): View
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $validated = $request->validate([
            'word_file' => ['required', 'file', 'extensions:docx', 'mimes:docx', 'max:10240'],
        ]);
        $preview = $importer->read($validated['word_file'], $bank->opsi_pg);
        $token = null;
        if ($preview['errors'] === [] && $preview['questions'] !== []) {
            $token = \Illuminate\Support\Str::random(48);
            $preview['option_count'] = $bank->opsi_pg;
            if (! Cache::store('file')->put($this->wordPreviewKey($request, $bank, $token), $preview, now()->addMinutes(30))) {
                throw new RuntimeException('Pratinjau Word tidak dapat disimpan.');
            }
        }

        return view('bank-soal.questions.word-preview', compact('bank', 'preview', 'token'));
    }

    public function wordConfirm(Request $request, int $bankSoal): RedirectResponse
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $validated = $request->validate(['token' => ['required', 'string', 'size:48', 'alpha_num:ascii']]);
        $key = $this->wordPreviewKey($request, $bank, $validated['token']);
        $cache = Cache::store('file');

        $count = $cache->lock($key.':lock', 120)->block(5, function () use ($cache, $key, $bank, $request) {
            $preview = $cache->get($key);
            if (! $preview) {
                return null;
            }

            $stored = [];
            try {
                DB::transaction(function () use ($bank, $preview, $request, &$stored) {
                    $lockedBank = $this->bankForUser($request->user(), $bank->id)->lockForUpdate()->firstOrFail();
                    if ($lockedBank->opsi_pg !== $preview['option_count']) {
                        throw ValidationException::withMessages(['word_file' => 'Jumlah opsi bank berubah. Unggah ulang dokumen sesuai template terbaru.']);
                    }
                    foreach ($preview['images'] as $name => $data) {
                        BankSoalMedia::storeWordImage($bank->id, $name, $data, $stored);
                    }
                    foreach ($preview['questions'] as $row) {
                        $question = $row['content'][0];
                        $choices = array_slice($row['content'], 1);
                        $lockedBank->butirSoal()->create([
                            'tipe_soal' => 'PG',
                            'pertanyaan_html' => e(WordQuestionImport::plainText($question)),
                            'opsi_json' => [
                                'word_question' => $question,
                                'options' => array_map(fn ($choice) => [
                                    'teks' => WordQuestionImport::plainText($choice),
                                    'word_content' => $choice,
                                ], $choices),
                            ],
                            'kunci_jawaban_json' => $row['key'],
                            'bobot_poin' => 1,
                            'is_draft' => false,
                        ]);
                    }
                    LogAktivitas::query()->create([
                        'aktor' => $request->user()->nama,
                        'aksi' => 'Mengimpor soal pilihan ganda dari Word ke bank '.$bank->kode_bank,
                        'tipe' => 'info',
                    ]);
                });
            } catch (Throwable $exception) {
                $this->deleteStoredImages($stored);
                throw $exception;
            }

            $cache->forget($key);

            return count($preview['questions']);
        });

        $destination = redirect()->route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'tambah' => 1]);
        return $count === null
            ? $destination->withErrors(['word_file' => 'Pratinjau sudah digunakan atau kedaluwarsa. Unggah ulang dokumen.'])
            : $destination->with('status', "{$count} soal pilihan ganda dari Word berhasil ditambahkan.");
    }

    private function wordPreviewKey(Request $request, BankSoal $bank, string $token): string
    {
        return "word-questions:{$request->user()->id}:{$bank->id}:{$token}";
    }

    public function store(Request $request, int $bankSoal): RedirectResponse
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $data = $this->validatedQuestion($request, $bank);
        $newImagePaths = [];
        $oldImagePaths = [];

        try {
            $attributes = $this->attributesFrom($request, $bank, $data, null, $newImagePaths, $oldImagePaths);
            $question = DB::transaction(function () use ($request, $bank, $attributes) {
                $question = $bank->butirSoal()->create($attributes);

                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Menambahkan butir soal '.$question->id.' ke bank '.$bank->kode_bank,
                    'tipe' => 'success',
                ]);

                return $question;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredImages($newImagePaths);
            throw $exception;
        }

        $this->deleteStoredImages($oldImagePaths);

        return $this->savedQuestionRedirect($request, $bank, $question, 'Butir soal berhasil ditambahkan.');
    }

    public function edit(Request $request, int $bankSoal, int $question): View
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $record = $bank->butirSoal()->findOrFail($question);

        return $this->formView($bank, $record);
    }

    public function update(Request $request, int $bankSoal, int $question): RedirectResponse
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $record = $bank->butirSoal()->findOrFail($question);

        if ($record->jawabanPeserta()->exists()) {
            return back()->withErrors([
                'butir_soal' => 'Butir soal tidak dapat diubah karena sudah memiliki jawaban peserta.',
            ]);
        }

        $data = $this->validatedQuestion($request, $bank, $record);
        $newImagePaths = [];
        $oldImagePaths = [];

        try {
            $attributes = $this->attributesFrom($request, $bank, $data, $record, $newImagePaths, $oldImagePaths);
            DB::transaction(function () use ($request, $bank, $record, $attributes) {
                $record->update($attributes);

                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Memperbarui butir soal '.$record->id.' di bank '.$bank->kode_bank,
                    'tipe' => 'info',
                ]);
            });
        } catch (Throwable $exception) {
            $this->deleteStoredImages($newImagePaths);
            throw $exception;
        }

        $this->deleteStoredImages($oldImagePaths);

        return $this->savedQuestionRedirect($request, $bank, $record, 'Butir soal berhasil diperbarui.');
    }

    private function savedQuestionRedirect(Request $request, BankSoal $bank, ButirSoal $question, string $message): RedirectResponse
    {
        if ($question->is_draft || $request->boolean('lanjut_edit')) {
            return redirect()->route('portal.question-banks.questions.edit', [$bank->id, $question->id])
                ->with('status', $question->is_draft ? 'Draf tersimpan. Lengkapi soal lalu klik Simpan Soal.' : $message);
        }

        return redirect()->route('portal.question-banks.questions.index', $bank->id)->with('status', $message);
    }

    public function destroy(Request $request, int $bankSoal, int $question): RedirectResponse
    {
        $bank = $this->bankForUser($request->user(), $bankSoal)->firstOrFail();
        $record = $bank->butirSoal()->findOrFail($question);

        if ($record->jawabanPeserta()->exists()) {
            return back()->withErrors([
                'hapus' => 'Butir soal tidak dapat dihapus karena sudah memiliki jawaban peserta.',
            ]);
        }

        $imagePaths = $this->imagePaths($record, $bank->id);

        DB::transaction(function () use ($request, $bank, $record) {
            $record->delete();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menghapus butir soal '.$record->id.' dari bank '.$bank->kode_bank,
                'tipe' => 'warning',
            ]);
        });

        $this->deleteStoredImages($imagePaths);

        return redirect()
            ->route('portal.question-banks.questions.index', $bank->id)
            ->with('status', 'Butir soal berhasil dihapus.');
    }

    public function destroyAll(Request $request, int $bankSoal): RedirectResponse
    {
        $request->validate(['konfirmasi' => ['required', 'accepted']]);

        [$count, $imagePaths, $resetCount] = DB::transaction(function () use ($request, $bankSoal) {
            $bank = $this->bankForUser($request->user(), $bankSoal)->lockForUpdate()->firstOrFail();
            $questions = $bank->butirSoal()->get(['id', 'gambar_soal_path', 'opsi_json']);
            if ($questions->isEmpty()) {
                return [0, [], 0];
            }

            $attemptIds = UjianPeserta::query()
                ->whereHas('jadwal', fn (Builder $schedule) => $schedule->where('bank_soal_id', $bank->id))
                ->where(fn (Builder $attempt) => $attempt->whereNotNull('mulai_pada')
                    ->orWhereNotNull('selesai_pada')
                    ->orWhereNotNull('soal_terpilih_json')
                    ->orWhereNotNull('nilai_otomatis')
                    ->orWhereNotNull('nilai_esai')
                    ->orWhereNotNull('nilai_akhir')
                    ->orWhereHas('jawaban'))
                ->orWhereHas('jawaban', fn (Builder $answers) => $answers->whereIntegerInRaw('butir_soal_id', $questions->modelKeys()))
                ->orderBy('id')->lockForUpdate()->pluck('id');

            JawabanPeserta::query()->whereIntegerInRaw('ujian_peserta_id', $attemptIds)->delete();
            $resetCount = UjianPeserta::query()->whereIntegerInRaw('id', $attemptIds)->update(UjianPeserta::RESET_PROGRESS);

            $imagePaths = $questions->flatMap(fn (ButirSoal $question) => $this->imagePaths($question, $bank->id))->all();
            $count = $bank->butirSoal()->whereIntegerInRaw('id', $questions->modelKeys())->delete();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => "Mengosongkan {$count} butir soal dari bank {$bank->kode_bank} dan mereset {$resetCount} pengerjaan ujian",
                'tipe' => 'warning',
            ]);

            return [$count, $imagePaths, $resetCount];
        });

        $this->deleteStoredImages($imagePaths);

        return redirect()->route('portal.question-banks.questions.index', $bankSoal)
            ->with('status', $count
                ? "{$count} butir soal dihapus dan {$resetCount} pengerjaan ujian direset."
                : 'Bank soal sudah kosong.');
    }

    private function formView(BankSoal $bank, ButirSoal $question): View
    {
        $question->loadMissing('bankSoal');

        return view('bank-soal.questions.form', [
            'bank' => $bank,
            'question' => $question,
            'tipeSoal' => self::TIPE_SOAL,
            'questionHtml' => $this->sanitizeRichText((string) old('pertanyaan_html', $question->pertanyaan_html ?? '')),
            'questionNumbers' => $bank->butirSoal()->orderBy('id')->get(['id', 'is_draft']),
        ]);
    }

    private function bankForUser(Pengguna $user, int $bankSoal): Builder
    {
        return BankSoal::query()
            ->whereKey($bankSoal)
            ->when($user->peran === 'guru', fn (Builder $query) => $query->where('guru_id', $user->id));
    }

    private function validatedQuestion(Request $request, BankSoal $bank, ?ButirSoal $question = null): array
    {
        $type = $request->input('tipe_soal');
        $draft = $request->boolean('simpan_draf');
        if ($draft && $question && ! $question->is_draft) {
            throw ValidationException::withMessages(['butir_soal' => 'Soal yang sudah valid harus tetap lengkap saat disimpan.']);
        }
        $rules = [
            'tipe_soal' => ['required', 'string', 'in:'.implode(',', array_keys(self::TIPE_SOAL))],
            'pertanyaan_html' => ['nullable', 'string', 'max:20000'],
            'gambar_soal' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'hapus_gambar_soal' => ['nullable', 'boolean'],
        ];

        if (in_array($type, ['PG', 'PG_KOMPLEKS'], true)) {
            $rules += [
                'opsi' => [$draft ? 'nullable' : 'required', 'array', 'list', ($draft ? 'max:' : 'size:').$bank->opsi_pg],
                'opsi.*' => ['nullable', 'string', 'max:2000'],
                'gambar_opsi' => ['nullable', 'array'],
                'gambar_opsi.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
                'hapus_gambar_opsi' => ['nullable', 'array'],
                'hapus_gambar_opsi.*' => ['nullable', 'boolean'],
            ];

            if ($type === 'PG') {
                $rules['kunci_opsi'] = [$draft ? 'nullable' : 'required', 'integer', 'between:0,'.($bank->opsi_pg - 1)];
            } else {
                $rules['kunci_opsi'] = [$draft ? 'nullable' : 'required', 'array', 'list', 'min:1'];
                $rules['kunci_opsi.*'] = ['required', 'integer', 'distinct', 'between:0,'.($bank->opsi_pg - 1)];
            }
        } elseif ($type === 'BENAR_SALAH') {
            $rules += [
                'pernyataan' => $draft ? ['nullable', 'array', 'list', 'max:50'] : ['required', 'array', 'list', 'min:2', 'max:50'],
                'pernyataan.*' => ['array:teks'],
                'pernyataan.*.teks' => [$draft ? 'nullable' : 'required', 'string', 'max:2000'],
                'kunci_pernyataan' => [$draft ? 'nullable' : 'required', 'array', 'list', 'max:50'],
                'kunci_pernyataan.*' => [$draft ? 'nullable' : 'required', 'boolean'],
            ];
        } elseif ($type === 'MENJODOHKAN') {
            $rules += [
                'pasangan' => $draft ? ['nullable', 'array', 'list', 'max:50'] : ['required', 'array', 'list', 'min:2', 'max:50'],
                'pasangan.*' => ['array:kiri,kanan'],
                'pasangan.*.kiri' => [$draft ? 'nullable' : 'required', 'string', 'max:2000'],
                'pasangan.*.kanan' => [$draft ? 'nullable' : 'required', 'string', 'max:2000'],
            ];
        } elseif ($type === 'ISIAN_SINGKAT') {
            $rules['kunci_isian'] = [$draft ? 'nullable' : 'required', 'string', 'max:2000'];
        } elseif ($type === 'ESAI') {
            $rules['rubrik_esai'] = [$draft ? 'nullable' : 'required', 'string', 'max:10000'];
        }

        $data = $request->validate($rules);
        $data['pertanyaan_html'] = $data['pertanyaan_html'] ?? '';
        $data['is_draft'] = $draft;
        if ($draft) {
            return $data;
        }

        $existingImageKept = $question?->gambar_soal_path && ! $request->boolean('hapus_gambar_soal');

        if (! $this->hasQuestionContent($data['pertanyaan_html']) && ! $request->hasFile('gambar_soal') && ! $existingImageKept
            && empty($question?->media_json['soal'])) {
            throw ValidationException::withMessages([
                'pertanyaan_html' => 'Isi pertanyaan atau unggah gambar soal.',
            ]);
        }

        if (in_array($type, ['PG', 'PG_KOMPLEKS'], true)) {
            $this->validateOptions($request, $data, $question);
        }

        if ($type === 'BENAR_SALAH') {
            $statementIndexes = range(0, count($data['pernyataan']) - 1);

            if (array_keys($data['pernyataan']) !== $statementIndexes || array_keys($data['kunci_pernyataan']) !== $statementIndexes) {
                throw ValidationException::withMessages([
                    'kunci_pernyataan' => 'Pilih jawaban untuk setiap pernyataan.',
                ]);
            }
        }

        return $data;
    }

    private function validateOptions(Request $request, array $data, ?ButirSoal $question): void
    {
        if (array_keys($data['opsi']) !== range(0, count($data['opsi']) - 1)) {
            throw ValidationException::withMessages([
                'opsi' => 'Daftar opsi harus diisi berurutan.',
            ]);
        }

        $existingOptions = data_get($question?->opsi_json, 'options', []);

        foreach ($data['opsi'] as $index => $text) {
            $imageUploaded = $request->hasFile("gambar_opsi.{$index}");
            $imageExists = ! empty($existingOptions[$index]['gambar_path']);
            $imageRemoved = (bool) ($data['hapus_gambar_opsi'][$index] ?? false);

            if (trim((string) $text) === '' && ! $imageUploaded && ! ($imageExists && ! $imageRemoved)
                && empty($question?->media_json['opsi'][$index])) {
                throw ValidationException::withMessages([
                    "opsi.{$index}" => 'Isi teks opsi atau unggah gambar untuk opsi ini.',
                ]);
            }
        }
    }

    private function attributesFrom(
        Request $request,
        BankSoal $bank,
        array $data,
        ?ButirSoal $question,
        array &$newImagePaths,
        array &$oldImagePaths,
    ): array {
        $previousMainImage = $question?->gambar_soal_path;
        $mainImage = $previousMainImage;

        if ($request->hasFile('gambar_soal')) {
            $mainImage = $this->storeImage($request->file('gambar_soal'), $bank->id, $newImagePaths);
            $this->queueOldImage($previousMainImage, $bank->id, $oldImagePaths);
        } elseif ((bool) ($data['hapus_gambar_soal'] ?? false)) {
            $mainImage = null;
            $this->queueOldImage($previousMainImage, $bank->id, $oldImagePaths);
        }

        $options = null;
        $answerKey = null;
        $rubric = null;

        if (in_array($data['tipe_soal'], ['PG', 'PG_KOMPLEKS'], true)) {
            $existingOptions = data_get($question?->opsi_json, 'options', []);
            $options = [];

            foreach (range(0, $bank->opsi_pg - 1) as $index) {
                $text = $data['opsi'][$index] ?? '';
                $previousOptionImage = $existingOptions[$index]['gambar_path'] ?? null;
                $optionImage = $previousOptionImage;

                if ($request->hasFile("gambar_opsi.{$index}")) {
                    $optionImage = $this->storeImage($request->file("gambar_opsi.{$index}"), $bank->id, $newImagePaths);
                    $this->queueOldImage($previousOptionImage, $bank->id, $oldImagePaths);
                } elseif ((bool) ($data['hapus_gambar_opsi'][$index] ?? false)) {
                    $optionImage = null;
                    $this->queueOldImage($previousOptionImage, $bank->id, $oldImagePaths);
                }

                $options[] = [
                    'teks' => trim((string) $text),
                    'gambar_path' => $optionImage,
                ];
                if ($data['tipe_soal'] === 'PG' && ! empty($existingOptions[$index]['word_content'])
                    && $options[$index]['teks'] === $existingOptions[$index]['teks']) {
                    $options[$index]['word_content'] = $existingOptions[$index]['word_content'];
                }
            }

            $answerKey = $data['tipe_soal'] === 'PG'
                ? (isset($data['kunci_opsi']) ? (int) $data['kunci_opsi'] : null)
                : array_map('intval', $data['kunci_opsi'] ?? []);
            $options = ['options' => $options];
        } elseif ($data['tipe_soal'] === 'BENAR_SALAH') {
            $options = ['statements' => array_values(array_map(
                fn (array $statement) => ['teks' => trim($statement['teks'] ?? '')],
                $data['pernyataan'] ?? []
            ))];
            foreach ($options['statements'] as $index => $statement) {
                $key = $data['kunci_pernyataan'][$index] ?? null;
                $answerKey[] = $key === null ? null : (bool) $key;
            }
        } elseif ($data['tipe_soal'] === 'MENJODOHKAN') {
            $pairs = array_values(array_map(fn (array $pair) => [
                'kiri' => trim($pair['kiri'] ?? ''),
                'kanan' => trim($pair['kanan'] ?? ''),
            ], $data['pasangan'] ?? []));
            $options = [
                'kiri' => array_column($pairs, 'kiri'),
                'kanan' => array_column($pairs, 'kanan'),
            ];
            $answerKey = array_keys($pairs);
        } elseif ($data['tipe_soal'] === 'ISIAN_SINGKAT') {
            $answerKey = ['jawaban' => trim($data['kunci_isian'] ?? '')];
        } elseif ($data['tipe_soal'] === 'ESAI') {
            $rubric = trim($data['rubrik_esai'] ?? '');
        }

        if ($question) {
            $oldImagePaths = array_merge($oldImagePaths, $this->replacedOptionImagePaths($question, $options, $bank->id));
        }

        $questionHtml = $this->sanitizeRichText($data['pertanyaan_html']);
        if ($data['tipe_soal'] === 'PG' && ! empty($question?->opsi_json['word_question'])
            && trim(html_entity_decode(strip_tags($questionHtml))) === WordQuestionImport::plainText($question->opsi_json['word_question'])) {
            $options['word_question'] = $question->opsi_json['word_question'];
        }

        return [
            'tipe_soal' => $data['tipe_soal'],
            'pertanyaan_html' => $questionHtml,
            'media_json' => $question?->media_json ? [
                'soal' => $question->media_json['soal'] ?? [],
                'opsi' => in_array($data['tipe_soal'], ['PG', 'PG_KOMPLEKS'], true)
                    ? array_intersect_key($question->media_json['opsi'] ?? [], $options['options'])
                    : [],
            ] : null,
            'gambar_soal_path' => $mainImage,
            'opsi_json' => $options,
            'kunci_jawaban_json' => $answerKey,
            'rubrik_esai' => $rubric,
            'bobot_poin' => $question?->bobot_poin ?? 1,
            'is_draft' => $data['is_draft'],
            'nomor_impor' => $question?->tipe_soal === $data['tipe_soal'] ? $question->nomor_impor : null,
        ];
    }

    private function replacedOptionImagePaths(ButirSoal $question, ?array $newOptions, int $bankId): array
    {
        $oldOptions = data_get($question->opsi_json, 'options', []);
        $newOptions = data_get($newOptions, 'options', []);
        $pathsToDelete = [];

        foreach ($oldOptions as $index => $option) {
            $oldPath = $option['gambar_path'] ?? null;
            $newPath = $newOptions[$index]['gambar_path'] ?? null;

            if ($oldPath && $oldPath !== $newPath && $this->isManagedImagePath($oldPath, $bankId)) {
                $pathsToDelete[] = $oldPath;
            }
        }

        return $pathsToDelete;
    }

    private function imagePaths(ButirSoal $question, int $bankId): array
    {
        $paths = [];
        $this->queueOldImage($question->gambar_soal_path, $bankId, $paths);

        foreach (data_get($question->opsi_json, 'options', []) as $option) {
            $this->queueOldImage($option['gambar_path'] ?? null, $bankId, $paths);
        }

        return array_values(array_unique($paths));
    }

    private function storeImage(?UploadedFile $file, int $bankId, array &$newImagePaths): string
    {
        if (! $file) {
            throw new RuntimeException('Berkas gambar tidak tersedia saat proses penyimpanan.');
        }

        $path = $file->store("bank-soal/{$bankId}/questions", 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Gambar soal gagal disimpan ke disk public.');
        }

        $newImagePaths[] = $path;

        return $path;
    }

    private function queueOldImage(?string $path, int $bankId, array &$paths): void
    {
        if ($path && $this->isManagedImagePath($path, $bankId)) {
            $paths[] = $path;
        }
    }

    private function isManagedImagePath(string $path, int $bankId): bool
    {
        return str_starts_with($path, "bank-soal/{$bankId}/questions/");
    }

    private function deleteStoredImages(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            try {
                if (! Storage::disk('public')->delete($path)) {
                    Log::warning('Gambar butir soal gagal dihapus dari disk public.', ['path' => $path]);
                }
            } catch (Throwable $exception) {
                Log::warning('Gambar butir soal gagal dihapus dari disk public.', [
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function hasQuestionContent(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($this->sanitizeRichText($html)))) !== '';
    }

    private function sanitizeRichText(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorState = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="rich-text-root">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorState);
        }

        if (! $loaded) {
            throw new RuntimeException('Konten pertanyaan tidak dapat diproses sebagai HTML.');
        }

        $root = $document->getElementsByTagName('div')->item(0);

        if (! $root) {
            throw new RuntimeException('Konten pertanyaan tidak memiliki elemen HTML yang valid.');
        }

        $this->sanitizeChildren($root);
        $safeHtml = '';

        foreach ($root->childNodes as $child) {
            $safeHtml .= $document->saveHTML($child);
        }

        return $safeHtml;
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);

                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::TAG_HTML_HAPUS_BESERTA_ISINYA, true)) {
                $parent->removeChild($child);

                continue;
            }

            $this->sanitizeChildren($child);

            if (in_array($tag, self::TAG_HTML_DIIZINKAN, true)) {
                while ($child->attributes->length > 0) {
                    $child->removeAttributeNode($child->attributes->item(0));
                }

                continue;
            }

            while ($child->firstChild) {
                $parent->insertBefore($child->firstChild, $child);
            }

            $parent->removeChild($child);
        }
    }
}
