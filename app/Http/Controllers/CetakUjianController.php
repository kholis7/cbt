<?php

namespace App\Http\Controllers;

use App\Exports\CetakNilaiExport;
use App\Models\IdentitasSekolah;
use App\Models\JadwalUjian;
use App\Models\JenisUjian;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CetakUjianController extends Controller
{
    public function attendance(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $applied = $request->boolean('tampilkan') || $request->anyFilled(['mapel_id', 'ruangan_id', 'sesi_id', 'kelas_id', 'jadwal_id']);
        $schedules = $applied ? $this->scheduleQuery($filters)
            ->with([
                'bankSoal.mataPelajaran',
                'jenisUjian',
                'sesi',
                'pengawas',
                'peserta' => fn ($participants) => $this->applyParticipantFilters($participants, $filters)
                    ->with(['siswa.kelas', 'siswa.ruangan']),
            ])
            ->orderByDesc('waktu_mulai')
            ->get() : collect();

        $sheets = $schedules->flatMap(fn (JadwalUjian $schedule) => $schedule->peserta
            ->groupBy(['siswa.ruangan_id', 'siswa.kelas_id'])
            ->flatMap(fn ($classes) => $classes->values()->map(fn ($participants) => [
                'schedule' => $schedule,
                'participants' => $participants,
                'roomName' => $participants->first()->siswa->ruangan?->nama_ruang,
                'className' => $participants->first()->siswa->kelas?->nama,
            ])));

        return view('cetak.daftar-hadir', $this->viewData($filters) + compact('sheets', 'applied'));
    }

    public function minutes(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $schedule = $filters['jadwal_id'] === null
            ? null
            : $this->scheduleQuery($filters)
                ->with([
                    'bankSoal.mataPelajaran',
                    'jenisUjian',
                    'sesi',
                    'pengawas',
                    'peserta' => fn ($participants) => $this->applyParticipantFilters($participants, $filters)
                        ->with(['siswa.kelas', 'siswa.ruangan'])
                        ->withCount('jawaban'),
                ])
                ->first();

        return view('cetak.berita-acara', $this->viewData($filters) + compact('schedule'));
    }

    public function grades(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $schedule = $filters['jadwal_id'] === null
            ? null
            : $this->scheduleQuery($filters)
                ->with([
                    'bankSoal.mataPelajaran',
                    'jenisUjian',
                    'sesi',
                    'peserta' => fn ($participants) => $this->applyParticipantFilters($participants, $filters)
                        ->with(['siswa.kelas', 'jawaban.butirSoal'])
                        ->withCount([
                            'jawaban as jawaban_benar_count' => fn (Builder $answers) => $answers->where('is_benar', true),
                            'jawaban as jawaban_salah_count' => fn (Builder $answers) => $answers->where('is_benar', false),
                        ]),
                ])
                ->first();

        return view('cetak.nilai', $this->viewData($filters) + compact('schedule'));
    }

    public function exportGrades(Request $request, JadwalUjian $schedule): BinaryFileResponse
    {
        $filters = $request->validate([
            'ruangan_id' => ['nullable', 'integer', Rule::exists('ruangan', 'id')],
            'sesi_id' => ['nullable', 'integer', Rule::exists('sesi_ujian', 'id')],
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')],
        ]);
        $filters = [
            'ruangan_id' => isset($filters['ruangan_id']) ? (int) $filters['ruangan_id'] : null,
            'sesi_id' => isset($filters['sesi_id']) ? (int) $filters['sesi_id'] : null,
            'kelas_id' => isset($filters['kelas_id']) ? (int) $filters['kelas_id'] : null,
        ];
        if ($filters['sesi_id'] !== null && $filters['sesi_id'] !== $schedule->sesi_id) {
            throw ValidationException::withMessages([
                'sesi_id' => 'Sesi tidak sesuai dengan jadwal ujian yang dipilih.',
            ]);
        }
        $participants = $schedule->peserta()
            ->whereHas('siswa', fn (Builder $student) => $student->where('peran', 'siswa'))
            ->when($filters['kelas_id'], fn (Builder $query, int $classId) => $query->whereHas(
                'siswa',
                fn (Builder $student) => $student->where('kelas_id', $classId),
            ))
            ->when($filters['ruangan_id'], fn (Builder $query, int $roomId) => $query->whereHas(
                'siswa',
                fn (Builder $student) => $student->where('ruangan_id', $roomId),
            ))
            ->with(['siswa.kelas', 'jawaban.butirSoal'])
            ->withCount([
                'jawaban as jawaban_benar_count' => fn (Builder $answers) => $answers->where('is_benar', true),
                'jawaban as jawaban_salah_count' => fn (Builder $answers) => $answers->where('is_benar', false),
            ])
            ->orderBy('siswa_id')
            ->get();

        return Excel::download(
            new CetakNilaiExport($participants),
            'nilai-ujian-'.$schedule->id.'-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    public function cards(Request $request): Response
    {
        return $this->renderCards($request, 'participant');
    }

    public function loginCards(Request $request): Response
    {
        return $this->renderCards($request, 'login');
    }

    public function scheduleCards(Request $request): Response
    {
        return $this->renderCards($request, 'schedule');
    }

    public function seatingChart(Request $request): View
    {
        $validated = $request->validate([
            'ruangan_id' => ['nullable', 'integer', Rule::exists('ruangan', 'id')],
            'sesi_id' => ['nullable', 'integer', Rule::exists('sesi_ujian', 'id')],
        ]);
        $roomId = (int) ($validated['ruangan_id'] ?? 0);
        $sessionId = (int) ($validated['sesi_id'] ?? 0);
        $applied = $request->boolean('tampilkan') || $request->anyFilled(['ruangan_id', 'sesi_id']);
        $students = $applied ? Pengguna::query()
            ->where('peran', 'siswa')
            ->where('status_aktif', 'Aktif')
            ->whereNotNull('ruangan_id')
            ->whereNotNull('sesi_id')
            ->when($roomId, fn (Builder $query) => $query->where('ruangan_id', $roomId))
            ->when($sessionId, fn (Builder $query) => $query->where('sesi_id', $sessionId))
            ->with(['ruangan:id,nama_ruang,denah_kolom,denah_baris', 'sesi:id,nama_sesi'])
            ->orderBy('ruangan_id')->orderBy('sesi_id')->orderBy('kelas_id')
            ->orderBy('no_peserta')->orderBy('id')
            ->get(['id', 'nama', 'no_peserta', 'foto_path', 'kelas_id', 'ruangan_id', 'sesi_id']) : collect();

        $charts = $students->groupBy(['ruangan_id', 'sesi_id'])->flatMap(fn ($bySession) => $bySession->values()
            ->map(function ($participants) {
                $participant = $participants->first();
                $room = $participant->ruangan;
                $rowCount = $room->denah_baris;
                $columnCount = $room->denah_kolom;
                $columns = array_fill(0, $columnCount, []);
                $classes = $participants->groupBy('kelas_id')->values();
                $laneCount = min($columnCount, $classes->count());

                foreach ($classes as $classIndex => $classStudents) {
                    $lanes = [];
                    for ($lane = $classIndex % $laneCount; $lane < $columnCount; $lane += $laneCount) {
                        $lanes[] = $lane;
                    }
                    foreach ($classStudents->values() as $index => $student) {
                        $columns[$lanes[$index % count($lanes)]][] = $student;
                    }
                }

                $overflow = collect($columns)->flatMap(fn (array $column) => array_slice($column, $rowCount));
                $seats = [];
                for ($row = 0; $row < $rowCount; $row++) {
                    foreach ($columns as $column) {
                        $seats[] = $column[$row] ?? $overflow->shift();
                    }
                }

                return [
                    'room' => $room->nama_ruang,
                    'session' => $participant->sesi->nama_sesi,
                    'rows' => array_chunk($seats, $columnCount),
                    'overflow' => $overflow,
                    'capacity' => $rowCount * $columnCount,
                    'participants' => $participants->count(),
                ];
            }));

        return view('cetak.denah-tempat-duduk', [
            'charts' => $charts,
            'identity' => IdentitasSekolah::query()->first(['nama_sekolah', 'tahun_ajaran']),
            'activeExamType' => JenisUjian::query()->where('status_aktif', true)->first(['nama']),
            'applied' => $applied,
            'roomId' => $roomId,
            'sessionId' => $sessionId,
            'rooms' => Ruangan::query()->orderBy('nama_ruang')->get(['id', 'nama_ruang']),
            'sessions' => SesiUjian::query()->orderBy('nama_sesi')->get(['id', 'nama_sesi']),
        ]);
    }

    private function renderCards(Request $request, string $mode): Response
    {
        $filters = $request->validate([
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')],
            'ruangan_id' => ['nullable', 'integer', Rule::exists('ruangan', 'id')],
            'sesi_id' => ['nullable', 'integer', Rule::exists('sesi_ujian', 'id')],
        ]);
        $filters = [
            'kelas_id' => isset($filters['kelas_id']) ? (int) $filters['kelas_id'] : null,
            'ruangan_id' => isset($filters['ruangan_id']) ? (int) $filters['ruangan_id'] : null,
            'sesi_id' => isset($filters['sesi_id']) ? (int) $filters['sesi_id'] : null,
        ];
        $applied = $request->boolean('tampilkan') || $request->anyFilled(['kelas_id', 'ruangan_id', 'sesi_id']);
        $students = $applied ? Pengguna::query()
            ->where('peran', 'siswa')
            ->where('status_aktif', 'Aktif')
            ->when($filters['kelas_id'], fn (Builder $query, int $classId) => $query->where('kelas_id', $classId))
            ->when($filters['ruangan_id'], fn (Builder $query, int $roomId) => $query->where('ruangan_id', $roomId))
            ->when($filters['sesi_id'], fn (Builder $query, int $sessionId) => $query->where('sesi_id', $sessionId))
            ->with(['level', 'kelas', 'kejuruan', 'ruangan', 'sesi'])
            ->orderBy('kelas_id')
            ->orderBy('nama')
            ->orderBy('id')
            ->get() : collect();

        $activeExamType = JenisUjian::query()->where('status_aktif', true)->orderBy('nama')->first();
        $classSchedules = collect();
        $classIds = $students->pluck('kelas_id')->filter()->unique();
        if ($mode === 'schedule' && $classIds->isNotEmpty()) {
            $targetClasses = fn ($query) => $query->whereIn('kelas.id', $classIds);
            $schedules = JadwalUjian::query()->where('status_aktif', true)
                ->when($activeExamType, fn ($query) => $query->where('jenis_ujian_id', $activeExamType->id))
                ->whereHas('bankSoal.kelas', $targetClasses)
                ->with(['bankSoal.mataPelajaran', 'bankSoal.kelas' => $targetClasses])
                ->orderBy('waktu_mulai')->orderBy('id')->get();

            foreach ($schedules as $schedule) {
                foreach ($schedule->bankSoal->kelas as $class) {
                    $classSchedules->getOrPut($class->id, collect())->push($schedule);
                }
            }

            $classSchedules = $classSchedules->map(fn ($schedules) => $schedules->unique(fn ($schedule) => [
                $schedule->bankSoal->mapel_id,
                $schedule->waktu_mulai->toDateTimeString(),
                $schedule->waktu_selesai->toDateTimeString(),
            ])->values());
        }

        return response()->view('cetak.kartu-peserta', [
            'students' => $students,
            'applied' => $applied,
            'filters' => $filters,
            'classes' => Kelas::query()->orderBy('nama')->get(['id', 'nama']),
            'rooms' => Ruangan::query()->orderBy('nama_ruang')->get(['id', 'nama_ruang']),
            'sessions' => SesiUjian::query()->orderBy('nama_sesi')->get(['id', 'nama_sesi']),
            'identity' => IdentitasSekolah::query()->first(),
            'activeExamType' => $activeExamType,
            'classSchedules' => $classSchedules,
            'mode' => $mode,
            'title' => match ($mode) {
                'login' => 'Cetak Kartu Login',
                'schedule' => 'Cetak Jadwal',
                default => 'Cetak Kartu Peserta Ujian',
            },
        ])->header('Cache-Control', 'no-store, private');
    }

    private function scheduleQuery(array $filters): Builder
    {
        return JadwalUjian::query()
            ->when($filters['jadwal_id'], fn (Builder $query, int $scheduleId) => $query->whereKey($scheduleId))
            ->when($filters['mapel_id'], fn (Builder $query, int $subjectId) => $query->whereHas(
                'bankSoal',
                fn (Builder $bank) => $bank->where('mapel_id', $subjectId),
            ))
            ->when($filters['sesi_id'], fn (Builder $query, int $sessionId) => $query->where('sesi_id', $sessionId))
            ->when($filters['kelas_id'] || $filters['ruangan_id'], fn (Builder $query) => $query->whereHas(
                'peserta',
                fn (Builder $participants) => $this->applyParticipantFilters($participants, $filters),
            ));
    }

    private function applyParticipantFilters(Builder|HasMany $participants, array $filters)
    {
        return $participants
            ->when($filters['kelas_id'], fn (Builder $query, int $classId) => $query->whereHas(
                'siswa',
                fn (Builder $student) => $student->where('kelas_id', $classId),
            ))
            ->when($filters['ruangan_id'], fn (Builder $query, int $roomId) => $query->whereHas(
                'siswa',
                fn (Builder $student) => $student->where('ruangan_id', $roomId),
            ))
            ->orderBy('siswa_id');
    }

    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'jadwal_id' => ['nullable', 'integer', Rule::exists('jadwal_ujian', 'id')],
            'mapel_id' => ['nullable', 'integer', Rule::exists('mata_pelajaran', 'id')],
            'ruangan_id' => ['nullable', 'integer', Rule::exists('ruangan', 'id')],
            'sesi_id' => ['nullable', 'integer', Rule::exists('sesi_ujian', 'id')],
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')],
        ]);

        return [
            'jadwal_id' => isset($filters['jadwal_id']) ? (int) $filters['jadwal_id'] : null,
            'mapel_id' => isset($filters['mapel_id']) ? (int) $filters['mapel_id'] : null,
            'ruangan_id' => isset($filters['ruangan_id']) ? (int) $filters['ruangan_id'] : null,
            'sesi_id' => isset($filters['sesi_id']) ? (int) $filters['sesi_id'] : null,
            'kelas_id' => isset($filters['kelas_id']) ? (int) $filters['kelas_id'] : null,
            'per_halaman' => null,
        ];
    }

    private function viewData(array $filters): array
    {
        return [
            'filters' => $filters,
            'scheduleOptions' => JadwalUjian::query()
                ->with(['bankSoal.mataPelajaran', 'jenisUjian', 'sesi'])
                ->orderByDesc('waktu_mulai')
                ->get(),
            'subjects' => MataPelajaran::query()->orderBy('nama_mapel')->get(['id', 'nama_mapel']),
            'classes' => Kelas::query()->orderBy('nama')->get(['id', 'nama']),
            'rooms' => Ruangan::query()->orderBy('nama_ruang')->get(['id', 'nama_ruang']),
            'sessions' => SesiUjian::query()->orderBy('nama_sesi')->get(['id', 'nama_sesi']),
            'identity' => IdentitasSekolah::query()->first(),
        ];
    }
}
