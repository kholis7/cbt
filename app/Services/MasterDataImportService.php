<?php

namespace App\Services;

use App\Imports\MasterDataWorkbookImport;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class MasterDataImportService
{
    private const MAX_ROWS_PER_SHEET = 2000;

    private const MAX_REPORTED_ERRORS = 100;

    public function import(UploadedFile $file, string $aktor, ?UploadedFile $photoZip = null): array
    {
        $workbook = new MasterDataWorkbookImport;
        Excel::import($workbook, $file);

        [$data, $errors, $errorCount] = $this->validateRows($workbook->rows(), $workbook->headings());

        if ($errorCount > 0) {
            $reportedErrors = array_slice($errors, 0, self::MAX_REPORTED_ERRORS);
            if ($errorCount > self::MAX_REPORTED_ERRORS) {
                $reportedErrors[] = 'Masih ada '.($errorCount - self::MAX_REPORTED_ERRORS).' kesalahan lain yang tidak ditampilkan.';
            }

            throw ValidationException::withMessages(['file' => $reportedErrors]);
        }

        $kelas = Kelas::query()
            ->whereIn('kode', array_column($data['Data_Siswa'], 'kelas'))
            ->get(['id', 'kode', 'level_id', 'kejuruan_id'])
            ->keyBy('kode');
        $sesi = SesiUjian::query()
            ->whereIn('kode_sesi', array_column($data['Data_Siswa'], 'sesi'))
            ->pluck('id', 'kode_sesi');
        $ruangan = Ruangan::query()
            ->whereIn('kode_ruang', array_column($data['Data_Siswa'], 'ruangan'))
            ->pluck('id', 'kode_ruang');

        $archive = new StudentPhotoArchive;
        $photos = $archive->read($photoZip, array_filter(array_column($data['Data_Siswa'], 'foto')));
        $paths = [];
        $oldPaths = [];
        $studentCounts = ['baru' => 0, 'diperbarui' => 0, 'dilewati' => 0];
        try {
            DB::transaction(function () use ($data, $aktor, $kelas, $sesi, $ruangan, $archive, $photos, &$paths, &$oldPaths, &$studentCounts) {
                foreach ($data['Data_Guru'] as $row) {
                    Pengguna::query()->create([
                        'peran' => $row['level_akses'] === 'Admin' ? 'admin' : 'guru',
                        'nama' => $row['nama'],
                        'username' => $row['username'],
                        'password' => Hash::make($row['password']),
                        'status_aktif' => 'Aktif',
                        'nip' => $row['nip'],
                        'level_akses' => $row['level_akses'],
                    ]);
                }

                foreach ($data['Data_Siswa'] as $row) {
                    $student = Pengguna::query()->where('peran', 'siswa')->where('no_peserta', $row['no_peserta'])->lockForUpdate()->first();
                    $isNew = $student === null;
                    $student ??= new Pengguna(['peran' => 'siswa', 'no_peserta' => $row['no_peserta']]);
                    $class = $kelas->get($row['kelas']);
                    $student->fill([
                        'nama' => $row['nama'],
                        'username' => $row['username'],
                        'status_aktif' => $row['status_aktif'] ?? $student->status_aktif ?? 'Aktif',
                        'level_id' => $class->level_id,
                        'kelas_id' => $class->id,
                        'kejuruan_id' => $class->kejuruan_id,
                        'sesi_id' => $sesi->get($row['sesi']),
                        'ruangan_id' => $ruangan->get($row['ruangan']),
                        'id_server' => $row['id_server'] ?? $student->id_server,
                    ]);
                    if ($isNew && $row['password'] === null) {
                        throw ValidationException::withMessages(['file' => "Password wajib untuk siswa baru {$row['no_peserta']}."]);
                    }
                    if ($row['password'] !== null && ($isNew || ! Hash::check($row['password'], $student->password))) {
                        $student->password = Hash::make($row['password']);
                        if ($student->getRawOriginal('password_tampil') !== null && $row['password_tampil'] === null) {
                            $student->password_tampil = $row['password'];
                        }
                    }
                    if ($row['password_tampil'] !== null) {
                        if (! Hash::check($row['password_tampil'], $student->password)) {
                            throw ValidationException::withMessages(['file' => "Password Tampil siswa {$row['no_peserta']} tidak cocok dengan password login."]);
                        }
                        if ($student->password_tampil !== $row['password_tampil']) {
                            $student->password_tampil = $row['password_tampil'];
                        }
                    }
                    $photo = $row['foto'] === null ? null : ($photos[mb_strtolower($row['foto'])] ?? (
                        $student->foto_path && $student->foto_nama_file === $row['foto'] ? null : $archive->staged($row['foto'])
                    ));
                    if ($row['foto'] !== null) {
                        $student->foto_nama_file = $row['foto'];
                    }
                    if ($photo !== null) {
                        [$extension, $contents] = $photo;
                        $disk = Storage::disk('public');
                        $oldPath = $student->foto_path;
                        if (! $oldPath || ! $disk->exists($oldPath) || $disk->checksum($oldPath, ['checksum_algo' => 'sha256']) !== hash('sha256', $contents)) {
                            $path = 'foto-siswa/'.Str::uuid().'.'.$extension;
                            $paths[] = $path;
                            if (! $disk->put($path, $contents)) {
                                throw new \RuntimeException('Foto siswa gagal disimpan.');
                            }
                            $student->foto_path = $path;
                            if ($oldPath) {
                                $oldPaths[] = $oldPath;
                            }
                        }
                    }
                    if ($isNew || $student->isDirty()) {
                        $student->save();
                        $studentCounts[$isNew ? 'baru' : 'diperbarui']++;
                    } else {
                        $studentCounts['dilewati']++;
                    }
                }

                foreach ($data['Data_Pelajaran'] as $row) {
                    MataPelajaran::query()->create([
                        'kode_mapel' => $row['kode_mapel'],
                        'nama_mapel' => $row['nama_mapel'],
                    ]);
                }

                LogAktivitas::query()->create([
                    'aktor' => $aktor,
                    'aksi' => 'Mengimpor data master: '.$this->summary($data),
                    'tipe' => 'success',
                ]);
            });
        } catch (\Throwable $error) {
            Storage::disk('public')->delete($paths);
            throw $error;
        }

        foreach (array_unique($oldPaths) as $path) {
            if (preg_match('#\Afoto-siswa/[a-zA-Z0-9_.-]+\z#', $path) && ! Pengguna::query()->where('foto_path', $path)->exists()) {
                Storage::disk('public')->delete($path);
            }
        }

        return array_map('count', $data) + ['siswa' => $studentCounts];
    }

    private function validateRows(array $sheets, array $headings): array
    {
        $definitions = [
            'Data_Siswa' => [
                'attributes' => [
                    'no_peserta' => 'nomor peserta',
                    'nama' => 'nama',
                    'kelas' => 'kode kelas',
                    'sesi' => 'kode sesi',
                    'ruangan' => 'kode ruangan',
                    'username' => 'username',
                    'password' => 'kata sandi',
                    'id_server' => 'ID server',
                    'status_aktif' => 'status',
                ],
                'rules' => [
                    'no_peserta' => ['required', 'string', 'max:255'],
                    'nama' => ['required', 'string', 'max:255'],
                    'kelas' => ['required', 'string', Rule::exists('kelas', 'kode')],
                    'sesi' => ['required', 'string', Rule::exists('sesi_ujian', 'kode_sesi')->where('status_aktif', true)],
                    'ruangan' => ['required', 'string', Rule::exists('ruangan', 'kode_ruang')],
                    'username' => ['required', 'string', 'max:255', Rule::unique('pengguna', 'username')],
                    'password' => ['nullable', 'string', 'min:8'],
                    'id_server' => ['nullable', 'string', 'max:255'],
                    'status_aktif' => ['nullable', Rule::in(['Aktif', 'Tidak Aktif'])],
                    'password_tampil' => ['nullable', 'string', 'max:72'],
                    'foto' => ['nullable', 'string', 'max:180', function ($attribute, $value, $fail) {
                        if (! StudentPhotoArchive::validName($value)) {
                            $fail('Foto harus berupa nama file JPG, PNG, atau WebP tanpa folder.');
                        }
                    }],
                ],
                'unique' => ['no_peserta', 'username'],
            ],
            'Data_Guru' => [
                'attributes' => [
                    'nip' => 'NIP/NIK/NUPTK',
                    'nama' => 'nama',
                    'username' => 'username',
                    'password' => 'kata sandi',
                    'level_akses' => 'level akses',
                ],
                'rules' => [
                    'nip' => ['required', 'string', 'max:255', Rule::unique('pengguna', 'nip')],
                    'nama' => ['required', 'string', 'max:255'],
                    'username' => ['required', 'string', 'max:255', Rule::unique('pengguna', 'username')],
                    'password' => ['required', 'string', 'min:8'],
                    'level_akses' => ['required', Rule::in(['Admin', 'Guru'])],
                ],
                'unique' => ['nip', 'username'],
            ],
            'Data_Pelajaran' => [
                'attributes' => [
                    'kode_mapel' => 'kode mata pelajaran',
                    'nama_mapel' => 'nama mata pelajaran',
                ],
                'rules' => [
                    'kode_mapel' => ['required', 'string', 'max:30', Rule::unique('mata_pelajaran', 'kode_mapel')],
                    'nama_mapel' => ['required', 'string', 'max:255'],
                ],
                'unique' => ['kode_mapel'],
            ],
        ];

        $validated = array_fill_keys(array_keys($definitions), []);
        $errors = [];
        $errorCount = 0;
        $seen = ['no_peserta' => [], 'nip' => [], 'username' => [], 'kode_mapel' => []];
        $totalRows = 0;

        foreach ($definitions as $sheetName => $definition) {
            $requiredHeadings = array_keys($definition['rules']);
            if ($sheetName === 'Data_Siswa') {
                $requiredHeadings = array_diff($requiredHeadings, ['id_server', 'status_aktif', 'password_tampil', 'foto']);
            }

            $missingHeadings = array_diff($requiredHeadings, $headings[$sheetName] ?? []);
            if ($missingHeadings !== []) {
                $this->addError(
                    $errors,
                    $errorCount,
                    "{$sheetName}: kolom wajib tidak ditemukan: ".implode(', ', $missingHeadings).'.'
                );

                continue;
            }

            $rows = $sheets[$sheetName] ?? [];
            $rowCount = count(array_filter($rows, fn (array $row) => $this->hasValues($row)));

            if ($rowCount > self::MAX_ROWS_PER_SHEET) {
                $this->addError($errors, $errorCount, "{$sheetName}: maksimal ".self::MAX_ROWS_PER_SHEET.' baris data per sheet.');

                continue;
            }

            foreach ($rows as $index => $row) {
                if (! $this->hasValues($row)) {
                    continue;
                }

                $totalRows++;
                $rowNumber = $index + 2;
                $normalized = $this->normalizeRow($row, array_keys($definition['rules']));
                $rules = $definition['rules'];
                if ($sheetName === 'Data_Siswa' && $normalized['no_peserta'] !== null) {
                    $existing = Pengguna::query()->where('no_peserta', $normalized['no_peserta'])->first();
                    if ($existing && $existing->peran !== 'siswa') {
                        $this->addError($errors, $errorCount, "{$sheetName} baris {$rowNumber}: nomor peserta sudah digunakan oleh akun lain.");

                        continue;
                    }
                    if ($existing) {
                        $rules['username'] = ['required', 'string', 'max:255', Rule::unique('pengguna', 'username')->ignore($existing)];
                    } else {
                        $rules['password'][] = 'required';
                    }
                }
                if ($this->unchangedReferenceRow($sheetName, $normalized)) {
                    continue;
                }
                $validator = Validator::make(
                    $normalized,
                    $rules,
                    [],
                    $definition['attributes']
                );

                foreach ($validator->errors()->all() as $message) {
                    $this->addError($errors, $errorCount, "{$sheetName} baris {$rowNumber}: {$message}");
                }

                foreach ($definition['unique'] as $column) {
                    $value = $normalized[$column] ?? null;
                    if (blank($value)) {
                        continue;
                    }

                    $key = mb_strtolower((string) $value);
                    if (isset($seen[$column][$key])) {
                        $this->addError($errors, $errorCount, "{$sheetName} baris {$rowNumber}: {$definition['attributes'][$column]} '{$value}' duplikat di dalam file.");
                    } else {
                        $seen[$column][$key] = true;
                    }
                }

                if ($validator->passes()) {
                    $validated[$sheetName][] = $normalized;
                }
            }
        }

        if ($totalRows === 0) {
            $this->addError($errors, $errorCount, 'File Excel tidak berisi baris data untuk diimpor.');
        }

        return [$validated, $errors, $errorCount];
    }

    private function unchangedReferenceRow(string $sheet, array $row): bool
    {
        if ($sheet === 'Data_Pelajaran' && $row['kode_mapel'] !== null && $row['nama_mapel'] !== null) {
            return MataPelajaran::query()->where('kode_mapel', $row['kode_mapel'])
                ->first()?->nama_mapel === $row['nama_mapel'];
        }

        if ($sheet !== 'Data_Guru' || in_array(null, $row, true) || ! in_array($row['level_akses'], ['Guru', 'Admin'], true)) {
            return false;
        }

        $teacher = Pengguna::query()->where('nip', $row['nip'])->first();

        return $teacher
            && $teacher->peran === ($row['level_akses'] === 'Admin' ? 'admin' : 'guru')
            && $teacher->nama === $row['nama']
            && $teacher->username === $row['username']
            && $teacher->level_akses === $row['level_akses']
            && Hash::check($row['password'], $teacher->password);
    }

    private function normalizeRow(array $row, array $columns): array
    {
        $normalized = [];

        foreach ($columns as $column) {
            $value = $row[$column] ?? null;
            $value = is_string($value) ? trim($value) : ($value === null ? null : (string) $value);
            $normalized[$column] = $value === '' ? null : $value;
        }

        return $normalized;
    }

    private function hasValues(array $row): bool
    {
        foreach ($row as $value) {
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

    private function summary(array $data): string
    {
        return count($data['Data_Siswa']).' siswa, '
            .count($data['Data_Guru']).' guru/admin, '
            .count($data['Data_Pelajaran']).' mata pelajaran';
    }
}
