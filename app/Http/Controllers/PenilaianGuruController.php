<?php

namespace App\Http\Controllers;

use App\Exports\PenilaianGuruExport;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PenilaianGuruController extends Controller
{
    public function __construct(private readonly PenilaianService $gradingService) {}

    public function essayIndex(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $attempts = $this->applyFilters(
            $this->teacherAttempts($request->user()->id)
                ->whereHas('jawaban.butirSoal', fn (Builder $query) => $query->where('tipe_soal', 'ESAI'))
                ->with([
                    'siswa.kelas',
                    'jadwal.bankSoal.mataPelajaran',
                    'jadwal.jenisUjian',
                    'jawaban' => fn ($query) => $query
                        ->whereHas('butirSoal', fn (Builder $question) => $question->where('tipe_soal', 'ESAI'))
                        ->with('butirSoal'),
                ])
                ->withCount([
                    'jawaban as essay_count' => fn (Builder $query) => $query
                        ->whereHas('butirSoal', fn (Builder $question) => $question->where('tipe_soal', 'ESAI')),
                    'jawaban as pending_essay_count' => fn (Builder $query) => $query
                        ->whereNull('skor_esai')
                        ->whereHas('butirSoal', fn (Builder $question) => $question->where('tipe_soal', 'ESAI')),
                ]),
            $filters,
        )
            ->orderByDesc('selesai_pada')
            ->paginate($filters['per_halaman'])
            ->withQueryString();

        return view('penilaian-guru.essays.index', [
            'attempts' => $attempts,
            'subjects' => $this->teacherSubjects($request->user()->id),
            'classes' => $this->teacherClasses($request->user()->id),
            'filters' => $filters,
        ]);
    }

    public function essayShow(Request $request, UjianPeserta $ujianPeserta): View
    {
        $attempt = $this->teacherAttempts($request->user()->id)
            ->with([
                'siswa.kelas',
                'jadwal.bankSoal.mataPelajaran',
                'jadwal.jenisUjian',
                'jawaban.butirSoal',
            ])
            ->findOrFail($ujianPeserta->id);
        $questions = $this->gradingService->questionsForAttempt($attempt)
            ->where('tipe_soal', 'ESAI')
            ->values();
        $answers = $attempt->jawaban->keyBy('butir_soal_id');

        return view('penilaian-guru.essays.show', compact('attempt', 'questions', 'answers'));
    }

    public function essayUpdate(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        $data = $request->validate([
            'scores' => ['required', 'array', 'min:1'],
            'scores.*' => ['required', 'numeric', 'min:0'],
            'comments' => ['nullable', 'array'],
            'comments.*' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $ujianPeserta, $data) {
            $attempt = $this->teacherAttempts($request->user()->id)
                ->with(['jadwal.bankSoal', 'siswa'])
                ->lockForUpdate()
                ->findOrFail($ujianPeserta->id);
            $this->gradingService->gradeEssayAnswers($attempt, $data['scores'], $data['comments'] ?? []);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menyimpan koreksi esai peserta '.$attempt->siswa->nama.' pada '.$attempt->jadwal->bankSoal->kode_bank,
                'tipe' => 'success',
            ]);
        });

        return redirect()->route('portal.teacher-grading.essays.show', $ujianPeserta)
            ->with('status', 'Koreksi esai berhasil disimpan.');
    }

    public function grades(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $attempts = $this->applyFilters(
            $this->teacherAttempts($request->user()->id)
                ->with([
                    'siswa.kelas',
                    'jadwal.bankSoal.mataPelajaran',
                    'jadwal.jenisUjian',
                    'jawaban.butirSoal',
                ])
                ->withCount([
                    'jawaban as correct_count' => fn (Builder $query) => $query->where('is_benar', true),
                    'jawaban as wrong_count' => fn (Builder $query) => $query->where('is_benar', false),
                    'jawaban as pending_essay_count' => fn (Builder $query) => $query
                        ->whereNull('skor_esai')
                        ->whereHas('butirSoal', fn (Builder $question) => $question->where('tipe_soal', 'ESAI')),
                ]),
            $filters,
        )
            ->orderByDesc('selesai_pada')
            ->paginate($filters['per_halaman'])
            ->withQueryString();

        return view('penilaian-guru.grades.index', [
            'attempts' => $attempts,
            'subjects' => $this->teacherSubjects($request->user()->id),
            'classes' => $this->teacherClasses($request->user()->id),
            'filters' => $filters,
        ]);
    }

    public function showAttempt(Request $request, UjianPeserta $ujianPeserta): View
    {
        $attempt = $this->teacherAttempts($request->user()->id)
            ->with([
                'siswa.kelas',
                'jadwal.bankSoal.mataPelajaran',
                'jadwal.jenisUjian',
                'jawaban.butirSoal',
            ])
            ->findOrFail($ujianPeserta->id);
        $questions = $this->gradingService->questionsForAttempt($attempt);
        $answers = $attempt->jawaban->keyBy('butir_soal_id');

        return view('penilaian-guru.grades.show', compact('attempt', 'questions', 'answers'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);
        $attempts = $this->applyFilters(
            $this->teacherAttempts($request->user()->id)
                ->with([
                    'siswa.kelas',
                    'jadwal.bankSoal.mataPelajaran',
                    'jawaban.butirSoal',
                ]),
            $filters,
        )->orderByDesc('selesai_pada')->get();

        return Excel::download(
            new PenilaianGuruExport($attempts),
            'rekap-nilai-guru-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    private function teacherAttempts(int $teacherId): Builder
    {
        return UjianPeserta::query()
            ->where('status', 'Selesai')
            ->whereNotNull('selesai_pada')
            ->whereHas('jadwal.bankSoal', fn (Builder $query) => $query->where('guru_id', $teacherId));
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['mapel_id'], fn (Builder $query, int $subjectId) => $query->whereHas(
                'jadwal.bankSoal',
                fn (Builder $bank) => $bank->where('mapel_id', $subjectId),
            ))
            ->when($filters['kelas_id'], fn (Builder $query, int $classId) => $query->whereHas(
                'siswa',
                fn (Builder $student) => $student->where('kelas_id', $classId),
            ));
    }

    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'mapel_id' => ['nullable', 'integer', Rule::exists('mata_pelajaran', 'id')],
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')],
            'per_halaman' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ]);

        return [
            'mapel_id' => isset($filters['mapel_id']) ? (int) $filters['mapel_id'] : null,
            'kelas_id' => isset($filters['kelas_id']) ? (int) $filters['kelas_id'] : null,
            'per_halaman' => (int) ($filters['per_halaman'] ?? 10),
        ];
    }

    private function teacherSubjects(int $teacherId): Collection
    {
        return MataPelajaran::query()
            ->whereHas('bankSoal', fn (Builder $query) => $query->where('guru_id', $teacherId))
            ->orderBy('nama_mapel')
            ->get(['id', 'nama_mapel']);
    }

    private function teacherClasses(int $teacherId): Collection
    {
        return Kelas::query()
            ->whereHas('siswa.ujianDiikuti.jadwal.bankSoal', fn (Builder $query) => $query->where('guru_id', $teacherId))
            ->orderBy('nama')
            ->get(['id', 'nama']);
    }
}
