<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Services\StudentExamHistory;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KosongkanDataController extends Controller
{
    public const CATEGORIES = [
        'jadwal_ujian' => 'Jadwal Ujian',
        'nilai' => 'Data Nilai',
        'pengumuman' => 'Pengumuman',
        'siswa' => 'Data Siswa',
        'guru' => 'Data Guru',
        'mata_pelajaran' => 'Mata Pelajaran',
        'kelas' => 'Kelas',
        'kejuruan' => 'Kejuruan',
        'level' => 'Level',
        'ruangan' => 'Ruangan',
        'sesi_ujian' => 'Sesi Ujian',
        'jenis_ujian' => 'Jenis Ujian',
    ];

    private const REFERENCES = [
        'siswa' => ['ujian_peserta' => 'siswa_id', 'pengumuman' => 'penulis_id'],
        'guru' => ['bank_soal' => 'guru_id', 'jadwal_ujian' => 'pengawas_id', 'pengumuman' => 'penulis_id', 'kelas' => 'wali_kelas_id', 'kejuruan' => 'kaprog_id'],
        'mata_pelajaran' => ['bank_soal' => 'mapel_id'],
        'kelas' => ['pengguna' => 'kelas_id', 'bank_soal_kelas' => 'kelas_id'],
        'kejuruan' => ['pengguna' => 'kejuruan_id', 'kelas' => 'kejuruan_id', 'bank_soal_kejuruan' => 'kejuruan_id'],
        'level' => ['pengguna' => 'level_id', 'kelas' => 'level_id'],
        'ruangan' => ['pengguna' => 'ruangan_id'],
        'sesi_ujian' => ['pengguna' => 'sesi_id', 'jadwal_ujian' => 'sesi_id'],
        'jenis_ujian' => ['jadwal_ujian' => 'jenis_ujian_id'],
    ];

    public function index(): View
    {
        return view('settings.clear-data', ['categories' => self::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('kosongkan', [
            'kategori' => ['required', 'array', 'list', 'min:1'],
            'kategori.*' => ['required', 'string', 'distinct', Rule::in(array_keys(self::CATEGORIES))],
            'konfirmasi' => ['required', 'in:KOSONGKAN'],
            'konfirmasi_password' => ['required', 'current_password'],
            'hapus_riwayat' => ['sometimes', 'boolean'],
        ]);
        $categories = array_intersect_key(self::CATEGORIES, array_flip($data['kategori']));
        $photos = [];
        try {
            $count = DB::transaction(function () use ($categories, $request, &$photos) {
                $total = 0;
                $attempts = 0;
                foreach ($categories as $category => $label) {
                    if ($category === 'nilai') {
                        $total += $this->clearGrades();

                        continue;
                    }

                    $isUser = in_array($category, ['siswa', 'guru'], true);
                    $query = DB::table($isUser ? 'pengguna' : $category);
                    if ($isUser) {
                        $query->where('peran', $category);
                    }
                    $columns = $isUser ? ['id', 'foto_path'] : ['id'];
                    $selected = $query->lockForUpdate()->get($columns);
                    $ids = $selected->pluck('id');
                    if ($ids->isEmpty()) {
                        continue;
                    }
                    if ($category === 'jadwal_ujian') {
                        StudentExamHistory::deleteForSchedules($ids);
                    }
                    if ($category === 'siswa' && $request->boolean('hapus_riwayat')) {
                        $attempts = StudentExamHistory::deleteFor($ids);
                    }
                    foreach (self::REFERENCES[$category] ?? [] as $table => $column) {
                        if (DB::table($table)->whereIntegerInRaw($column, $ids)->exists()) {
                            throw (ValidationException::withMessages([
                                'kategori' => "{$label} masih digunakan oleh data lain. Tidak ada kategori yang dikosongkan.",
                            ]))->errorBag('kosongkan');
                        }
                    }
                    if ($isUser) {
                        $photos = array_merge($photos, $selected->pluck('foto_path')->filter(
                            fn ($path) => is_string($path) && preg_match('#\Afoto-siswa/[a-zA-Z0-9_.-]+\z#', $path),
                        )->all());
                        if (config('session.driver') === 'database') {
                            DB::connection(config('session.connection'))->table(config('session.table'))
                                ->whereIntegerInRaw('user_id', $ids)->delete();
                        }
                    }
                    $total += $query->whereIntegerInRaw('id', $ids)->delete();
                }
                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Mengosongkan data: '.implode(', ', $categories)." ({$total} baris, {$attempts} riwayat ujian siswa)",
                    'tipe' => 'warning',
                ]);

                return $total;
            });
        } catch (QueryException $error) {
            if (! in_array((string) $error->getCode(), ['23000', '23503'], true)) {
                throw $error;
            }
            throw (ValidationException::withMessages(['kategori' => 'Data masih terhubung dengan data lain. Tidak ada kategori yang dikosongkan.']))
                ->errorBag('kosongkan');
        }
        foreach (array_unique($photos) as $path) {
            if (! DB::table('pengguna')->where('foto_path', $path)->exists()) {
                Storage::disk('public')->delete($path);
            }
        }

        return redirect()->route('portal.settings.clear-data.index')
            ->with('status_kosongkan', "{$count} baris data dikosongkan atau dihapus.");
    }

    private function clearGrades(): int
    {
        $scores = ['nilai_otomatis' => null, 'nilai_esai' => null, 'nilai_akhir' => null];
        $attempts = DB::table('ujian_peserta')
            ->where(function ($query) {
                $query->whereNotNull('nilai_otomatis')
                    ->orWhereNotNull('nilai_esai')
                    ->orWhereNotNull('nilai_akhir');
            })
            ->update($scores);

        $answers = DB::table('jawaban_peserta')
            ->whereNotNull('skor_esai')
            ->update(['skor_esai' => null]);

        return $attempts + $answers;
    }
}
