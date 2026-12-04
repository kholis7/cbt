<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\JenisUjian;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterDataController extends Controller
{
    public function index(Request $request, string $dataset): View
    {
        $configuration = $this->configuration($dataset);
        $filters = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'per_halaman' => ['nullable', Rule::in([10, 25, 50, 100])],
        ]);
        $model = $configuration['model'];
        $cari = $filters['cari'] ?? null;
        $perHalaman = (int) ($filters['per_halaman'] ?? 10);

        $records = $model::query()
            ->with($configuration['eager'] ?? [])
            ->withCount($configuration['counts'] ?? [])
            ->when($cari, function ($query, $cari) use ($configuration) {
                $query->where(function ($query) use ($cari, $configuration) {
                    foreach ($configuration['search'] as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $query->{$method}($column, 'like', "%{$cari}%");
                    }
                });
            })
            ->orderBy($configuration['sort'] ?? $configuration['search'][0])
            ->paginate($perHalaman)
            ->withQueryString();

        return view('master-data.shared.index', compact(
            'dataset',
            'configuration',
            'records',
            'cari',
            'perHalaman'
        ));
    }

    public function create(string $dataset): View
    {
        $configuration = $this->configuration($dataset);
        $model = $configuration['model'];

        return view('master-data.shared.form', [
            'dataset' => $dataset,
            'configuration' => $configuration,
            'record' => new $model($configuration['defaults'] ?? []),
            'options' => $this->options($configuration),
        ]);
    }

    public function store(Request $request, string $dataset): RedirectResponse
    {
        $configuration = $this->configuration($dataset);
        $data = $this->validatedData($request, $configuration);
        $model = $configuration['model'];
        $record = new $model;

        if ($dataset === 'jenis-ujian') {
            DB::transaction(function () use ($data, $record) {
                JenisUjian::query()->lockForUpdate()->get(['id']);
                $this->setActiveExamType($record, $data);
            });
        } else {
            $record->fill($data)->save();
        }

        return redirect()
            ->route('portal.master-data.index', ['dataset' => $dataset])
            ->with('status', $configuration['singular'].' berhasil ditambahkan.');
    }

    public function edit(string $dataset, int $record): View
    {
        $configuration = $this->configuration($dataset);

        return view('master-data.shared.form', [
            'dataset' => $dataset,
            'configuration' => $configuration,
            'record' => $this->findRecord($configuration, $record),
            'options' => $this->options($configuration),
        ]);
    }

    public function update(Request $request, string $dataset, int $record): RedirectResponse
    {
        $configuration = $this->configuration($dataset);
        $modelRecord = $this->findRecord($configuration, $record);
        $data = $this->validatedData($request, $configuration, $modelRecord);

        if ($dataset === 'jenis-ujian') {
            DB::transaction(function () use ($data, $modelRecord) {
                JenisUjian::query()->lockForUpdate()->get(['id']);
                $this->setActiveExamType($modelRecord, $data);
            });
        } else {
            $modelRecord->update($data);
        }

        return redirect()
            ->route('portal.master-data.index', ['dataset' => $dataset])
            ->with('status', $configuration['singular'].' berhasil diperbarui.');
    }

    public function destroy(string $dataset, int $record): RedirectResponse
    {
        $configuration = $this->configuration($dataset);
        $modelRecord = $this->findRecord($configuration, $record);

        foreach ($configuration['dependencies'] ?? [] as $relation => $label) {
            if ($modelRecord->{$relation}()->exists()) {
                return back()->withErrors([
                    'hapus' => $configuration['singular'].' tidak dapat dihapus karena masih digunakan oleh '.$label.'.',
                ]);
            }
        }

        $modelRecord->delete();

        return redirect()
            ->route('portal.master-data.index', ['dataset' => $dataset])
            ->with('status', $configuration['singular'].' berhasil dihapus.');
    }

    private function configuration(string $dataset): array
    {
        $configurations = [
            'kejuruan' => [
                'model' => Kejuruan::class,
                'singular' => 'Data kejuruan',
                'title' => 'Data Kejuruan',
                'description' => 'Kelola kompetensi keahlian dan kepala program.',
                'search' => ['kode', 'nama'],
                'eager' => ['kaprog'],
                'counts' => ['kelas'],
                'columns' => [
                    ['label' => 'Kode', 'attribute' => 'kode'],
                    ['label' => 'Nama Kejuruan', 'attribute' => 'nama'],
                    ['label' => 'Kepala Program', 'attribute' => 'kaprog.nama', 'empty' => 'Belum ditentukan'],
                    ['label' => 'Kelas', 'attribute' => 'kelas_count'],
                ],
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode Kejuruan', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['kejuruan', 'kode']],
                    ['name' => 'nama', 'label' => 'Nama Kejuruan', 'rules' => ['required', 'string', 'max:255']],
                    ['name' => 'kaprog_id', 'label' => 'Kepala Program', 'type' => 'select', 'options' => 'guru', 'rules' => ['nullable', 'integer', 'exists:pengguna,id']],
                ],
                'dependencies' => [
                    'kelas' => 'kelas',
                    'bankSoal' => 'bank soal',
                ],
            ],
            'kelas' => [
                'model' => Kelas::class,
                'singular' => 'Data kelas',
                'title' => 'Data Kelas',
                'description' => 'Kelola kelas, level, kejuruan, dan wali kelas.',
                'search' => ['kode', 'nama'],
                'eager' => ['level', 'kejuruan', 'waliKelas'],
                'counts' => ['siswa'],
                'columns' => [
                    ['label' => 'Kode', 'attribute' => 'kode'],
                    ['label' => 'Nama Kelas', 'attribute' => 'nama'],
                    ['label' => 'Level', 'attribute' => 'level.nama'],
                    ['label' => 'Kejuruan', 'attribute' => 'kejuruan.nama'],
                    ['label' => 'Wali Kelas', 'attribute' => 'waliKelas.nama', 'empty' => 'Belum ditentukan'],
                    ['label' => 'Siswa', 'attribute' => 'siswa_count'],
                ],
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode Kelas', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['kelas', 'kode']],
                    ['name' => 'nama', 'label' => 'Nama Kelas', 'rules' => ['required', 'string', 'max:255']],
                    ['name' => 'level_id', 'label' => 'Level', 'type' => 'select', 'options' => 'level', 'rules' => ['required', 'integer', 'exists:level,id']],
                    ['name' => 'kejuruan_id', 'label' => 'Kejuruan', 'type' => 'select', 'options' => 'kejuruan', 'rules' => ['required', 'integer', 'exists:kejuruan,id']],
                    ['name' => 'wali_kelas_id', 'label' => 'Wali Kelas', 'type' => 'select', 'options' => 'guru', 'rules' => ['nullable', 'integer', 'exists:pengguna,id']],
                ],
                'dependencies' => [
                    'siswa' => 'data siswa',
                    'bankSoal' => 'bank soal',
                ],
            ],
            'mata-pelajaran' => [
                'model' => MataPelajaran::class,
                'singular' => 'Mata pelajaran',
                'title' => 'Data Pelajaran',
                'description' => 'Kelola kode dan nama mata pelajaran.',
                'search' => ['kode_mapel', 'nama_mapel'],
                'columns' => [
                    ['label' => 'Kode Mapel', 'attribute' => 'kode_mapel'],
                    ['label' => 'Nama Mata Pelajaran', 'attribute' => 'nama_mapel'],
                ],
                'fields' => [
                    ['name' => 'kode_mapel', 'label' => 'Kode Mapel', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['mata_pelajaran', 'kode_mapel']],
                    ['name' => 'nama_mapel', 'label' => 'Nama Mata Pelajaran', 'rules' => ['required', 'string', 'max:255']],
                ],
                'dependencies' => ['bankSoal' => 'bank soal'],
            ],
            'ruangan' => [
                'model' => Ruangan::class,
                'singular' => 'Data ruangan',
                'title' => 'Data Ruangan',
                'description' => 'Kelola kode, nama, dan susunan kursi ruang ujian.',
                'search' => ['kode_ruang', 'nama_ruang'],
                'columns' => [
                    ['label' => 'Kode Ruang', 'attribute' => 'kode_ruang'],
                    ['label' => 'Nama Ruang', 'attribute' => 'nama_ruang'],
                    ['label' => 'Kolom Denah', 'attribute' => 'denah_kolom'],
                    ['label' => 'Baris Denah', 'attribute' => 'denah_baris'],
                ],
                'fields' => [
                    ['name' => 'kode_ruang', 'label' => 'Kode Ruang', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['ruangan', 'kode_ruang']],
                    ['name' => 'nama_ruang', 'label' => 'Nama Ruang', 'rules' => ['required', 'string', 'max:255']],
                    ['name' => 'denah_kolom', 'label' => 'Kolom Denah (1-'.Ruangan::MAX_DENAH_COLUMNS.')', 'type' => 'number', 'rules' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Ruangan::MAX_DENAH_COLUMNS]],
                    ['name' => 'denah_baris', 'label' => 'Baris Denah (1-'.Ruangan::MAX_DENAH_ROWS.')', 'type' => 'number', 'rules' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Ruangan::MAX_DENAH_ROWS]],
                ],
            ],
            'sesi' => [
                'model' => SesiUjian::class,
                'singular' => 'Data sesi',
                'title' => 'Data Sesi',
                'description' => 'Kelola pembagian sesi ujian tanpa pengaturan jam.',
                'search' => ['kode_sesi', 'nama_sesi'],
                'counts' => ['peserta'],
                'columns' => [
                    ['label' => 'Kode Sesi', 'attribute' => 'kode_sesi'],
                    ['label' => 'Nama Sesi', 'attribute' => 'nama_sesi'],
                    ['label' => 'Peserta', 'attribute' => 'peserta_count'],
                    ['label' => 'Status', 'attribute' => 'status_aktif', 'type' => 'status'],
                ],
                'fields' => [
                    ['name' => 'kode_sesi', 'label' => 'Kode Sesi', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['sesi_ujian', 'kode_sesi']],
                    ['name' => 'nama_sesi', 'label' => 'Nama Sesi', 'rules' => ['required', 'string', 'max:255']],
                    ['name' => 'status_aktif', 'label' => 'Sesi aktif', 'type' => 'checkbox', 'rules' => ['required', 'boolean']],
                ],
                'defaults' => ['status_aktif' => true],
                'dependencies' => ['jadwalUjian' => 'jadwal ujian'],
            ],
            'jenis-ujian' => [
                'model' => JenisUjian::class,
                'singular' => 'Jenis ujian',
                'title' => 'Data Jenis Ujian',
                'description' => 'Hanya satu jenis ujian dapat aktif pada satu waktu.',
                'search' => ['kode', 'nama', 'keterangan'],
                'columns' => [
                    ['label' => 'Kode', 'attribute' => 'kode'],
                    ['label' => 'Nama Jenis Ujian', 'attribute' => 'nama'],
                    ['label' => 'Keterangan', 'attribute' => 'keterangan', 'empty' => '-'],
                    ['label' => 'Status', 'attribute' => 'status_aktif', 'type' => 'status'],
                ],
                'fields' => [
                    ['name' => 'kode', 'label' => 'Kode', 'rules' => ['required', 'string', 'max:30'], 'unique' => ['jenis_ujian', 'kode']],
                    ['name' => 'nama', 'label' => 'Nama Jenis Ujian', 'rules' => ['required', 'string', 'max:255']],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'rules' => ['nullable', 'string']],
                    ['name' => 'status_aktif', 'label' => 'Aktifkan jenis ujian ini', 'type' => 'checkbox', 'rules' => ['required', 'boolean']],
                ],
                'defaults' => ['status_aktif' => false],
                'dependencies' => ['jadwalUjian' => 'jadwal ujian'],
            ],
        ];

        abort_unless(isset($configurations[$dataset]), 404);

        return $configurations[$dataset];
    }

    private function validatedData(Request $request, array $configuration, ?Model $record = null): array
    {
        $rules = [];

        foreach ($configuration['fields'] as $field) {
            $fieldRules = $field['rules'];
            if (isset($field['unique'])) {
                [$table, $column] = $field['unique'];
                $fieldRules[] = Rule::unique($table, $column)->ignore($record?->getKey());
            }
            $rules[$field['name']] = $fieldRules;
        }

        return $request->validate($rules);
    }

    private function findRecord(array $configuration, int $id): Model
    {
        $model = $configuration['model'];

        return $model::query()->findOrFail($id);
    }

    private function options(array $configuration): array
    {
        $options = [];

        foreach ($configuration['fields'] as $field) {
            if (! isset($field['options'])) {
                continue;
            }

            $options[$field['name']] = match ($field['options']) {
                'guru' => Pengguna::query()
                    ->where('peran', 'guru')
                    ->where('status_aktif', 'Aktif')
                    ->orderBy('nama')
                    ->get(['id', 'nama']),
                'level' => Level::query()->orderBy('nama')->get(['id', 'nama']),
                'kejuruan' => Kejuruan::query()->orderBy('nama')->get(['id', 'nama']),
            };
        }

        return $options;
    }

    private function setActiveExamType(JenisUjian $record, array $data): void
    {
        if ($data['status_aktif']) {
            $activeTypes = JenisUjian::query()->where('status_aktif', true);

            if ($record->exists) {
                $activeTypes->where('id', '<>', $record->getKey());
            }

            $activeTypes->update(['status_aktif' => false]);
        }

        $record->fill($data)->save();
    }
}
