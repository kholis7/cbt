<?php

namespace App\Http\Controllers;

use App\Exports\LegerNilaiExport;
use App\Models\IdentitasSekolah;
use App\Models\JadwalUjian;
use App\Models\JenisUjian;
use App\Models\Kelas;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LegerNilaiController extends Controller
{
    public function index(Request $request): View
    {
        return view('penilaian-guru.leger', $this->ledger($request));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $ledger = $this->ledger($request);

        return Excel::download(
            new LegerNilaiExport($ledger),
            'leger-nilai-kelas-'.$ledger['class']->id.'.xlsx',
        )->setPrivate();
    }

    private function ledger(Request $request): array
    {
        $filters = $request->validate([
            'kelas_id' => ['nullable', 'integer', 'min:1'],
            'jenis_ujian_id' => ['nullable', 'integer', 'exists:jenis_ujian,id'],
        ]);

        $user = $request->user();
        $curriculumAccess = IdentitasSekolah::query()->find(1)?->grantsCurriculumAccess($user) ?? false;
        $classQuery = $curriculumAccess ? Kelas::query() : $user->kelasWali();
        $classes = $classQuery->orderBy('nama')->orderBy('id')->get(['id', 'nama']);
        $class = isset($filters['kelas_id']) ? $classes->find((int) $filters['kelas_id']) : $classes->first();
        abort_unless($class, 403);

        $examTypes = JenisUjian::query()->orderByDesc('status_aktif')->orderBy('nama')->get();
        $examType = isset($filters['jenis_ujian_id']) ? $examTypes->find((int) $filters['jenis_ujian_id']) : $examTypes->first();
        $students = $class->siswa()->where('peran', 'siswa')->orderBy('nama')->orderBy('id')->get(['id', 'nama', 'no_peserta']);
        $studentIds = $students->modelKeys();

        $schedules = $examType ? JadwalUjian::query()
            ->where('jenis_ujian_id', $examType->id)
            ->where(fn (Builder $query) => $query
                ->whereHas('bankSoal.kelas', fn (Builder $classes) => $classes->whereKey($class->id))
                ->orWhereHas('peserta', fn (Builder $participants) => $participants->whereIntegerInRaw('siswa_id', $studentIds)))
            ->with(['bankSoal.mataPelajaran', 'peserta' => fn ($participants) => $participants->whereIntegerInRaw('siswa_id', $studentIds)])
            ->orderByDesc('waktu_mulai')->orderByDesc('id')->get() : collect();

        $subjects = $schedules->map(fn (JadwalUjian $schedule) => $schedule->bankSoal->mataPelajaran)
            ->unique('id')->sortBy('nama_mapel', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $attemptsByStudent = $schedules->flatMap(fn (JadwalUjian $schedule) => $schedule->peserta
            ->each(fn (UjianPeserta $attempt) => $attempt->setRelation('jadwal', $schedule)))
            ->groupBy('siswa_id');

        $scores = [];
        $now = now();
        foreach ($attemptsByStudent as $studentId => $attempts) {
            foreach ($attempts->groupBy('jadwal.bankSoal.mapel_id') as $subjectId => $subjectAttempts) {
                $graded = $subjectAttempts->first(fn (UjianPeserta $attempt) => $attempt->status === 'Selesai'
                    && $attempt->selesai_pada !== null && $attempt->nilai_akhir !== null);
                if ($graded) {
                    $scores[$studentId][$subjectId] = $graded->nilai_akhir;
                    continue;
                }

                $latest = $subjectAttempts->first();
                $attended = $subjectAttempts->contains(fn (UjianPeserta $attempt) => $attempt->mulai_pada !== null
                    || $attempt->selesai_pada !== null);
                if (! $attended && $now->gte($latest->jadwal->waktu_selesai)) {
                    $scores[$studentId][$subjectId] = 0;
                }
            }
        }

        return compact('classes', 'class', 'examTypes', 'examType', 'students', 'subjects', 'scores');
    }
}
