<?php

namespace App\Http\Controllers;

use App\Exports\RekapNilaiExport;
use App\Models\JawabanPeserta;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapNilaiController extends Controller
{
    public function __construct(private readonly PenilaianService $gradingService) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $attempts = null;

        if ($request->hasAny(['mapel_id', 'kelas_id', 'per_halaman'])) {
            $attempts = $this->applyFilters($this->completedAttempts()->with([
                'siswa.kelas',
                'jadwal.bankSoal.mataPelajaran',
                'jadwal.jenisUjian',
                'jawaban.butirSoal',
            ])->withCount([
                'jawaban as correct_count' => fn (Builder $query) => $query->where('is_benar', true),
                'jawaban as wrong_count' => fn (Builder $query) => $query->where('is_benar', false),
                'jawaban as pending_essay_count' => fn (Builder $query) => $query
                    ->whereNull('skor_esai')
                    ->whereHas('butirSoal', fn (Builder $question) => $question->where('tipe_soal', 'ESAI')),
            ]), $filters)
                ->orderByDesc('selesai_pada')
                ->paginate($filters['per_halaman'])
                ->withQueryString();
        }

        return view('rekap-nilai.index', [
            'attempts' => $attempts,
            'subjects' => MataPelajaran::query()->orderBy('nama_mapel')->get(['id', 'nama_mapel']),
            'classes' => Kelas::query()->orderBy('nama')->get(['id', 'nama']),
            'filters' => $filters,
        ]);
    }

    public function showAttempt(Request $request, UjianPeserta $ujianPeserta): View
    {
        $filters = $this->validatedFilters($request);
        $attempt = $this->completedAttempts()
            ->with(['siswa.kelas', 'jadwal.bankSoal.mataPelajaran', 'jadwal.jenisUjian', 'jawaban.butirSoal'])
            ->findOrFail($ujianPeserta->id);
        $questions = $this->gradingService->questionsForAttempt($attempt);
        $answers = $attempt->jawaban->keyBy('butir_soal_id');

        return view('penilaian-guru.grades.show', [
            'attempt' => $attempt,
            'questions' => $questions,
            'answers' => $answers,
            'backUrl' => route('portal.reports.index', $filters),
        ]);
    }

    public function essayShow(Request $request, UjianPeserta $ujianPeserta): View
    {
        $filters = $this->validatedFilters($request);
        $attempt = $this->completedAttempts()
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

        return view('penilaian-guru.essays.show', [
            'attempt' => $attempt,
            'questions' => $questions,
            'answers' => $answers,
            'backUrl' => route('portal.reports.index', $filters),
            'updateUrl' => route('portal.reports.essays.update', ['ujianPeserta' => $attempt->id] + $filters),
        ]);
    }

    public function essayUpdate(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        $filters = $this->validatedFilters($request);
        $data = $request->validate([
            'scores' => ['required', 'array', 'min:1'],
            'scores.*' => ['required', 'numeric', 'min:0'],
            'comments' => ['nullable', 'array'],
            'comments.*' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $ujianPeserta, $data) {
            $attempt = $this->completedAttempts()
                ->with(['jadwal.bankSoal', 'siswa'])
                ->lockForUpdate()
                ->findOrFail($ujianPeserta->id);
            $this->gradingService->gradeEssayAnswers($attempt, $data['scores'], $data['comments'] ?? []);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menyimpan koreksi esai melalui rekap nilai untuk peserta '.$attempt->siswa->nama,
                'tipe' => 'success',
            ]);
        });

        return redirect()
            ->route('portal.reports.essays.show', ['ujianPeserta' => $ujianPeserta->id] + $filters)
            ->with('status', 'Koreksi esai berhasil disimpan.');
    }

    public function retry(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        $filters = $this->validatedFilters($request);

        DB::transaction(function () use ($request, $ujianPeserta) {
            $attempt = UjianPeserta::query()
                ->with(['jadwal', 'siswa'])
                ->lockForUpdate()
                ->findOrFail($ujianPeserta->id);

            if (
                $attempt->status !== 'Selesai'
                || ! $attempt->selesai_pada
                || ! $attempt->jadwal->ulang_kkm
                || $attempt->nilai_akhir === null
                || (float) $attempt->nilai_akhir >= (float) $attempt->jadwal->kkm
            ) {
                throw ValidationException::withMessages([
                    'ulang' => 'Ujian ulang hanya dapat diberikan jika diizinkan jadwal dan nilai akhir peserta di bawah KKM.',
                ]);
            }

            $attempt->jawaban()->delete();
            $attempt->update([
                'mulai_pada' => null,
                'selesai_pada' => null,
                'soal_terpilih_json' => null,
                'komposisi_nilai_json' => null,
                'fokus_hilang_pada' => null,
                'status' => 'Mengerjakan',
                'jumlah_pelanggaran' => 0,
                'jumlah_benar' => 0,
                'jumlah_salah' => 0,
                'nilai_otomatis' => null,
                'nilai_esai' => null,
                'nilai_akhir' => null,
                'heartbeat_terakhir' => null,
            ]);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Memberikan ujian ulang kepada peserta '.$attempt->siswa->nama,
                'tipe' => 'warning',
            ]);
        });

        return redirect()
            ->route('portal.reports.index', $filters)
            ->with('status', 'Sesi peserta direset untuk ujian ulang. Jawaban dan nilai sebelumnya telah dihapus.');
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        return Excel::download(
            $this->reportExport($request),
            'rekap-nilai-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    public function export(Request $request): StreamedResponse
    {
        $export = $this->reportExport($request);

        return response()->streamDownload(function () use ($export) {
            $output = fopen('php://output', 'wb');
            if (! is_resource($output)) {
                throw new \RuntimeException('Tidak dapat membuka aliran ekspor CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fwrite($output, "sep=;\r\n");
            fputcsv($output, $export->headings(), ';', '"', '', "\r\n");

            foreach ($export->collection() as $attempt) {
                $row = $export->map($attempt);
                for ($index = 0; $index < 5; $index++) {
                    $row[$index] = $this->spreadsheetText($row[$index]);
                }
                fputcsv($output, $row, ';', '"', '', "\r\n");
            }

            fclose($output);
        }, 'rekap-nilai-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function reportExport(Request $request): RekapNilaiExport
    {
        $filters = $this->validatedFilters($request);
        $attempts = $this->applyFilters($this->completedAttempts()->with([
            'siswa.kelas',
            'jadwal.bankSoal.mataPelajaran',
            'jadwal.jenisUjian',
            'jawaban.butirSoal',
        ]), $filters)
            ->orderByDesc('selesai_pada')
            ->get();

        return new RekapNilaiExport($attempts);
    }

    private function completedAttempts(): Builder
    {
        return UjianPeserta::query()
            ->where('status', 'Selesai')
            ->whereNotNull('selesai_pada')
            ->whereHas('jadwal');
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

    private function spreadsheetText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return preg_match('/^[\s]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
