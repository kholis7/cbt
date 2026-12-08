<?php

namespace App\Http\Controllers;

use App\Models\BankSoal;
use App\Models\FilePendukung;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Services\BankSoalMedia;
use App\Services\UjianSiswaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class BankSoalController extends Controller
{
    private const KOMPOSISI_DEFAULT = [
        'PG' => ['created' => 0, 'shown' => 0, 'weight' => 0],
        'PG_KOMPLEKS' => ['created' => 0, 'shown' => 0, 'weight' => 0],
        'BENAR_SALAH' => ['created' => 0, 'shown' => 0, 'weight' => 0],
        'MENJODOHKAN' => ['created' => 0, 'shown' => 0, 'weight' => 0],
        'ISIAN_SINGKAT' => ['created' => 0, 'shown' => 0, 'weight' => 0],
        'ESAI' => ['created' => 0, 'shown' => 0, 'weight' => 0],
    ];

    private const TIPE_SOAL = [
        'PG' => 'Pilihan Ganda',
        'PG_KOMPLEKS' => 'PG Kompleks',
        'BENAR_SALAH' => 'Benar / Salah',
        'MENJODOHKAN' => 'Menjodohkan',
        'ISIAN_SINGKAT' => 'Isian Singkat',
        'ESAI' => 'Esai / Uraian',
    ];

    public function index(Request $request, UjianSiswaService $examService): View
    {
        $filters = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'validitas' => ['nullable', Rule::in(['valid', 'belum-valid'])],
            'per_halaman' => ['nullable', Rule::in([10, 25, 50, 100])],
        ]);
        $cari = $filters['cari'] ?? null;
        $validitas = $filters['validitas'] ?? null;
        $perHalaman = (int) ($filters['per_halaman'] ?? 10);

        $query = $this->queryForUser($request->user())
            ->when($cari, function (Builder $query, string $cari) {
                $query->where(function (Builder $query) use ($cari) {
                    $query->where('kode_bank', 'like', "%{$cari}%")
                        ->orWhereHas('mataPelajaran', fn (Builder $mapel) => $mapel->where('nama_mapel', 'like', "%{$cari}%"))
                        ->orWhereHas('guru', fn (Builder $guru) => $guru->where('nama', 'like', "%{$cari}%"))
                        ->orWhereHas('kejuruan', fn (Builder $kejuruan) => $kejuruan->where('nama', 'like', "%{$cari}%"))
                        ->orWhereHas('kelas', fn (Builder $kelas) => $kelas->where('nama', 'like', "%{$cari}%"));
                });
            });
        if ($validitas !== null) {
            $matchingIds = $examService->banksWithReadiness($query, $validitas === 'valid')->pluck('id')->all();
            $query->whereIntegerInRaw('id', $matchingIds);
        }

        $banks = $query
            ->with([
                'mataPelajaran', 'guru', 'kejuruan', 'kelas',
                'butirSoal' => fn ($query) => $query->where('is_draft', false)->select(['id', 'bank_soal_id', 'tipe_soal', 'media_json', 'opsi_json']),
            ])
            ->withCount(['butirSoal', 'filePendukung', 'jadwalUjian'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perHalaman)
            ->withQueryString();

        return view('bank-soal.index', [
            'banks' => $banks,
            'readiness' => $banks->getCollection()->mapWithKeys(fn (BankSoal $bank) => [$bank->id => $examService->bankReadinessIssues($bank)]),
            'cari' => $cari,
            'validitas' => $validitas,
            'perHalaman' => $perHalaman,
            'guruOptions' => $request->user()->peran === 'admin'
                ? Pengguna::query()->where('peran', 'guru')->where('status_aktif', 'Aktif')->orderBy('nama')->get(['id', 'nama'])
                : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $bankSoal = new BankSoal([
            'opsi_pg' => 4,
            'status_aktif' => true,
            'komposisi_json' => self::KOMPOSISI_DEFAULT,
        ]);

        return view('bank-soal.form', [
            'bankSoal' => $bankSoal,
            'options' => $this->options($request->user()),
            'tipeSoal' => self::TIPE_SOAL,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $bankSoal = null;

        DB::transaction(function () use ($request, $data, &$bankSoal) {
            $bankSoal = BankSoal::query()->create($this->attributesFor($request, $data));
            $bankSoal->kejuruan()->sync($data['kejuruan_ids']);
            $bankSoal->kelas()->sync($data['kelas_ids']);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Membuat bank soal '.$bankSoal->kode_bank,
                'tipe' => 'success',
            ]);
        });

        return redirect()
            ->route('portal.question-banks.index')
            ->with('status', 'Bank soal '.$bankSoal->kode_bank.' berhasil dibuat.');
    }

    public function edit(Request $request, int $bankSoal): View
    {
        $record = $this->queryForUser($request->user())->findOrFail($bankSoal);

        return view('bank-soal.form', [
            'bankSoal' => $record->load(['kejuruan', 'kelas']),
            'options' => $this->options($request->user(), $record),
            'tipeSoal' => self::TIPE_SOAL,
        ]);
    }

    public function update(Request $request, int $bankSoal): RedirectResponse
    {
        $record = $this->queryForUser($request->user())->findOrFail($bankSoal);
        $data = $this->validatedData($request);

        if ($record->kode_bank !== $data['kode_bank'] && $record->filePendukung()->exists()) {
            throw ValidationException::withMessages([
                'kode_bank' => 'Kode bank tidak dapat diubah selama masih memiliki file pendukung.',
            ]);
        }

        DB::transaction(function () use ($request, $record, $data) {
            $record->update($this->attributesFor($request, $data));
            $record->kejuruan()->sync($data['kejuruan_ids']);
            $record->kelas()->sync($data['kelas_ids']);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Memperbarui bank soal '.$record->kode_bank,
                'tipe' => 'info',
            ]);
        });

        return redirect()
            ->route('portal.question-banks.index')
            ->with('status', 'Bank soal '.$record->kode_bank.' berhasil diperbarui.');
    }

    public function destroy(Request $request, int $bankSoal): RedirectResponse
    {
        $record = $this->queryForUser($request->user())->findOrFail($bankSoal);

        if ($record->butirSoal()->exists() || $record->filePendukung()->exists() || $record->jadwalUjian()->exists()) {
            return back()->withErrors([
                'hapus' => 'Bank soal tidak dapat dihapus selama masih memiliki butir soal, file pendukung, atau jadwal ujian.',
            ]);
        }

        DB::transaction(function () use ($request, $record) {
            $kodeBank = $record->kode_bank;
            $record->delete();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menghapus bank soal '.$kodeBank,
                'tipe' => 'warning',
            ]);
        });

        return redirect()
            ->route('portal.question-banks.index')
            ->with('status', 'Bank soal berhasil dihapus.');
    }

    public function copy(Request $request, int $bankSoal): RedirectResponse
    {
        $source = $this->queryForUser($request->user())
            ->with(['kejuruan', 'kelas', 'butirSoal', 'filePendukung'])
            ->findOrFail($bankSoal);

        $rules = [
            'kode_bank' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('bank_soal', 'kode_bank')],
        ];
        if ($request->user()->peran === 'admin') {
            $rules['guru_id'] = [
                'required',
                'integer',
                Rule::exists('pengguna', 'id')->where(fn ($query) => $query->where('peran', 'guru')->where('status_aktif', 'Aktif')),
            ];
        }

        $data = $request->validate($rules);
        $kodeBank = mb_strtoupper(trim($data['kode_bank']));
        if (BankSoal::query()->where('kode_bank', $kodeBank)->exists()) {
            throw ValidationException::withMessages([
                'kode_bank' => 'Kode bank sudah digunakan.',
            ]);
        }

        $createdPaths = [];

        try {
            $copy = DB::transaction(function () use ($request, $source, $data, $kodeBank, &$createdPaths) {
                $copy = BankSoal::query()->create([
                    'kode_bank' => $kodeBank,
                    'mapel_id' => $source->mapel_id,
                    'guru_id' => $request->user()->peran === 'admin' ? $data['guru_id'] : $request->user()->id,
                    'opsi_pg' => $source->opsi_pg,
                    'status_aktif' => $source->status_aktif,
                    'komposisi_json' => $source->komposisi_json,
                ]);
                $copy->kejuruan()->sync($source->kejuruan->modelKeys());
                $copy->kelas()->sync($source->kelas->modelKeys());

                foreach (Storage::disk('public')->files(BankSoalMedia::directory($source->id)) as $path) {
                    $this->copyStoredAsset($path, $source->id, $copy->id, $createdPaths, 'media');
                }

                foreach ($source->butirSoal as $question) {
                    $options = $question->opsi_json;
                    if (is_array($options) && isset($options['options'])) {
                        foreach ($options['options'] as &$option) {
                            if (! empty($option['gambar_path'])) {
                                $option['gambar_path'] = $this->copyStoredAsset(
                                    $option['gambar_path'],
                                    $source->id,
                                    $copy->id,
                                    $createdPaths
                                );
                            }
                        }
                        unset($option);
                    }

                    $questionImage = $question->gambar_soal_path
                        ? $this->copyStoredAsset($question->gambar_soal_path, $source->id, $copy->id, $createdPaths)
                        : null;

                    $copy->butirSoal()->create([
                        'tipe_soal' => $question->tipe_soal,
                        'pertanyaan_html' => $question->pertanyaan_html,
                        'gambar_soal_path' => $questionImage,
                        'media_json' => $question->media_json,
                        'opsi_json' => $options,
                        'kunci_jawaban_json' => $question->kunci_jawaban_json,
                        'rubrik_esai' => $question->rubrik_esai,
                        'bobot_poin' => $question->bobot_poin,
                        'is_draft' => $question->is_draft,
                        'nomor_impor' => $question->nomor_impor,
                    ]);
                }

                foreach ($source->filePendukung as $supportFile) {
                    $path = $this->copyStoredAsset($supportFile->path_file, $source->id, $copy->id, $createdPaths, 'supporting');
                    FilePendukung::query()->create([
                        'nama_file' => $supportFile->nama_file,
                        'path_file' => $path,
                        'tipe_file' => $supportFile->tipe_file,
                        'ukuran_kb' => $supportFile->ukuran_kb,
                        'kode_bank' => $copy->kode_bank,
                    ]);
                }

                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Menyalin bank soal '.$source->kode_bank.' menjadi '.$copy->kode_bank,
                    'tipe' => 'success',
                ]);

                return $copy;
            });
        } catch (Throwable $exception) {
            $this->deleteCopiedAssets($createdPaths);
            throw $exception;
        }

        return redirect()
            ->route('portal.question-banks.index')
            ->with('status', 'Bank soal berhasil disalin menjadi '.$copy->kode_bank.'.');
    }

    private function queryForUser(Pengguna $pengguna): Builder
    {
        return BankSoal::query()
            ->when($pengguna->peran === 'guru', fn (Builder $query) => $query->where('guru_id', $pengguna->id));
    }

    private function options(Pengguna $pengguna, ?BankSoal $bankSoal = null): array
    {
        $guruQuery = Pengguna::query()
            ->where(function ($query) use ($bankSoal) {
                $query->where(function ($query) {
                    $query->where('peran', 'guru')->where('status_aktif', 'Aktif');
                });

                if ($bankSoal) {
                    $query->orWhere('id', $bankSoal->guru_id);
                }
            })
            ->orderBy('nama');

        return [
            'mataPelajaran' => MataPelajaran::query()->orderBy('nama_mapel')->get(['id', 'kode_mapel', 'nama_mapel']),
            'kejuruan' => Kejuruan::query()->with('kelas')->orderBy('nama')->get(['id', 'kode', 'nama']),
            'kelas' => Kelas::query()->with('kejuruan')->orderBy('nama')->get(['id', 'kode', 'nama', 'kejuruan_id']),
            'guru' => $pengguna->peran === 'admin'
                ? $guruQuery->get(['id', 'nama', 'nip'])
                : collect(),
        ];
    }

    private function validatedData(Request $request): array
    {
        $request->merge([
            'kode_bank' => mb_strtoupper(trim((string) $request->input('kode_bank'))),
        ]);

        $rules = [
            'kode_bank' => ['required', 'string', 'max:255', Rule::unique('bank_soal', 'kode_bank')->ignore($request->route('bankSoal'))],
            'mapel_id' => ['required', 'integer', Rule::exists('mata_pelajaran', 'id')],
            'opsi_pg' => ['required', 'integer', Rule::in([4, 5])],
            'status_aktif' => ['required', 'boolean'],
            'kejuruan_ids' => ['required', 'array', 'min:1'],
            'kejuruan_ids.*' => ['required', 'integer', 'distinct', Rule::exists('kejuruan', 'id')],
            'kelas_ids' => ['required', 'array', 'min:1'],
            'kelas_ids.*' => ['required', 'integer', 'distinct', Rule::exists('kelas', 'id')],
            'komposisi' => ['required', 'array:'.implode(',', array_keys(self::TIPE_SOAL))],
        ];

        if ($request->user()->peran === 'admin') {
            $currentOwnerId = $request->route('bankSoal')
                ? BankSoal::query()->whereKey($request->route('bankSoal'))->value('guru_id')
                : null;
            $rules['guru_id'] = [
                'required',
                'integer',
                Rule::exists('pengguna', 'id')->where(function ($query) use ($currentOwnerId) {
                    $query->where('peran', 'guru')->where(function ($query) use ($currentOwnerId) {
                        $query->where('status_aktif', 'Aktif');

                        if ($currentOwnerId) {
                            $query->orWhere('id', $currentOwnerId);
                        }
                    });
                }),
            ];
        }

        foreach (array_keys(self::TIPE_SOAL) as $tipe) {
            $rules["komposisi.{$tipe}"] = ['required', 'array:created,shown,weight'];
            $rules["komposisi.{$tipe}.created"] = ['required', 'integer', 'min:0', 'max:65535'];
            $rules["komposisi.{$tipe}.shown"] = ['required', 'integer', 'min:0', 'max:65535', "lte:komposisi.{$tipe}.created"];
            $rules["komposisi.{$tipe}.weight"] = ['required', 'integer', 'min:0', 'max:100'];
        }

        $data = $request->validate($rules);
        $totalBobot = array_sum(array_column($data['komposisi'], 'weight'));

        $komposisiKosong = $totalBobot === 0 && array_sum(array_column($data['komposisi'], 'created')) === 0;
        if (! $komposisiKosong && $totalBobot !== 100) {
            throw ValidationException::withMessages([
                'komposisi' => 'Total bobot keenam tipe soal harus berjumlah 100%.',
            ]);
        }

        $kelasTerpilih = Kelas::query()
            ->whereIn('id', $data['kelas_ids'])
            ->pluck('kejuruan_id')
            ->unique()
            ->sort()
            ->values()
            ->all();
        $jurusanTerpilih = collect($data['kejuruan_ids'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        if ($kelasTerpilih !== $jurusanTerpilih) {
            throw ValidationException::withMessages([
                'kelas_ids' => 'Pilih setidaknya satu kelas untuk setiap jurusan, dan pastikan semua kelas sesuai jurusan yang dipilih.',
            ]);
        }

        return $data;
    }

    private function attributesFor(Request $request, array $data): array
    {
        return [
            'kode_bank' => $data['kode_bank'],
            'mapel_id' => $data['mapel_id'],
            'guru_id' => $request->user()->peran === 'admin' ? $data['guru_id'] : $request->user()->id,
            'opsi_pg' => $data['opsi_pg'],
            'status_aktif' => $data['status_aktif'],
            'komposisi_json' => $data['komposisi'],
        ];
    }

    private function copyStoredAsset(string $sourcePath, int $sourceBankId, int $targetBankId, array &$createdPaths, string $kind = 'questions'): string
    {
        $sourcePrefix = "bank-soal/{$sourceBankId}/{$kind}/";
        if (! str_starts_with($sourcePath, $sourcePrefix) || ! Storage::disk('public')->exists($sourcePath)) {
            throw new RuntimeException('Berkas bank soal sumber tidak ditemukan atau berada di luar direktori yang dikelola.');
        }

        $targetDirectory = "bank-soal/{$targetBankId}/{$kind}";
        $targetPath = $targetDirectory.'/'.basename($sourcePath);
        if (Storage::disk('public')->exists($targetPath)) {
            $targetPath = $targetDirectory.'/'.uniqid('', true).'-'.basename($sourcePath);
        }

        if (! Storage::disk('public')->copy($sourcePath, $targetPath)) {
            throw new RuntimeException('Berkas bank soal gagal disalin ke bank baru.');
        }

        $createdPaths[] = $targetPath;

        return $targetPath;
    }

    private function deleteCopiedAssets(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            try {
                if (! Storage::disk('public')->delete($path)) {
                    report(new RuntimeException("Berkas hasil salin gagal dibersihkan: {$path}"));
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
