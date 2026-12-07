<?php

namespace App\Http\Controllers;

use App\Models\ButirSoal;
use App\Models\JadwalUjian;
use App\Models\JawabanPeserta;
use App\Models\LogAktivitas;
use App\Models\PengaturanSistem;
use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use App\Services\TokenUjianService;
use App\Services\UjianSiswaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UjianSiswaController extends Controller
{
    public function __construct(
        private readonly UjianSiswaService $examService,
        private readonly TokenUjianService $tokenService,
        private readonly PenilaianService $gradingService,
    ) {}

    public function index(Request $request): View
    {
        $this->gradingService->finishPending(UjianPeserta::query()->where('siswa_id', $request->user()->id));
        $today = today()->toDateString();
        $now = now();
        $attempts = UjianPeserta::query()
            ->where('siswa_id', $request->user()->id)
            ->where(function (Builder $query) use ($today, $now) {
                $query->whereHas('jadwal', fn (Builder $schedule) => $schedule->whereDate('waktu_mulai', $today))
                    ->orWhere('status', 'Selesai')
                    ->orWhere(function (Builder $started) use ($now) {
                        $started->whereNotNull('mulai_pada')
                            ->whereHas('jadwal', fn (Builder $schedule) => $schedule->where('waktu_selesai', '<', $now));
                    });
            })
            ->with([
                'jadwal.jenisUjian',
                'jadwal.sesi',
                'jadwal.bankSoal' => fn ($query) => $query
                    ->withCount(['butirSoal' => fn ($questions) => $questions->where('is_draft', false)])
                    ->with('mataPelajaran'),
            ])
            ->withCount('jawaban')
            ->get()
            ->sortBy(function (UjianPeserta $attempt) use ($now): array {
                $schedule = $attempt->jadwal;
                $priority = match (true) {
                    $attempt->status === 'Selesai' => 3,
                    $schedule->status_aktif && $now->gte($schedule->waktu_mulai)
                        && $now->lt($schedule->waktu_selesai) => 0,
                    $now->lt($schedule->waktu_mulai) => 1,
                    default => 2,
                };
                $startsAt = $schedule->waktu_mulai->getTimestamp();

                return [$priority, $priority < 2 ? $startsAt : -$startsAt, $attempt->id];
            })->values();

        return view('ujian-siswa.index', compact('attempts', 'today'));
    }

    public function start(Request $request, JadwalUjian $schedule): RedirectResponse
    {
        $data = $request->validate([
            'token' => [$schedule->pakai_token ? 'required' : 'nullable', 'string', 'max:32'],
        ]);
        $studentId = $request->user()->id;
        $attempt = UjianPeserta::query()
            ->where('jadwal_id', $schedule->id)
            ->where('siswa_id', $studentId)
            ->firstOrFail();

        if ($attempt->status === 'Selesai') {
            return redirect()->route('portal.student-exams.index')
                ->with('status', 'Ujian ini sudah selesai dikerjakan.');
        }
        if ($attempt->mulai_pada) {
            return redirect()->route('portal.student-exams.show', $attempt);
        }
        if (! $schedule->status_aktif || now()->lt($schedule->waktu_mulai) || now()->gte($schedule->waktu_selesai)) {
            throw ValidationException::withMessages([
                'jadwal' => 'Ujian belum tersedia atau waktu pengerjaan sudah berakhir.',
            ]);
        }

        if ($schedule->pakai_token && ! $this->tokenService->matchesActiveToken($data['token'])) {
            throw ValidationException::withMessages([
                'token' => 'Token tidak valid atau sudah kedaluwarsa. Minta token terbaru kepada Proktor.',
            ]);
        }

        DB::transaction(function () use ($attempt, $studentId, $schedule) {
            // Keep the bank available until the selected questions are saved on the attempt.
            $bank = $schedule->bankSoal()->sharedLock()->firstOrFail();
            $lockedAttempt = UjianPeserta::query()->lockForUpdate()->findOrFail($attempt->id);
            abort_unless($lockedAttempt->siswa_id === $studentId, 404);
            if ($lockedAttempt->status === 'Selesai') {
                throw ValidationException::withMessages([
                    'jadwal' => 'Ujian ini sudah selesai dikerjakan.',
                ]);
            }
            if ($lockedAttempt->mulai_pada) {
                return;
            }

            $lockedAttempt->update([
                'mulai_pada' => now(),
                'status' => 'Mengerjakan',
                'soal_terpilih_json' => $this->examService->selectQuestions($schedule, $attempt->id)->pluck('id')->all(),
                'komposisi_nilai_json' => $bank->komposisi_json ?? [],
                'fokus_hilang_pada' => null,
                'heartbeat_terakhir' => now(),
            ]);
        });

        return redirect()->route('portal.student-exams.show', $attempt);
    }

    public function show(Request $request, UjianPeserta $ujianPeserta): View|RedirectResponse
    {
        $attempt = $this->participantForStudent($ujianPeserta, $request->user()->id);
        if (! $attempt->mulai_pada) {
            return redirect()->route('portal.student-exams.index')
                ->withErrors(['jadwal' => 'Mulai ujian dari halaman Ruang Ujian terlebih dahulu.']);
        }
        if ($attempt->status === 'Selesai') {
            return redirect()->route('portal.student-exams.index')
                ->with('status', 'Ujian ini sudah selesai dikerjakan.');
        }
        if (now()->gte($this->deadline($attempt))) {
            $this->finishAutomatically($attempt->id);

            return redirect()->route('portal.student-exams.index')
                ->with('status', 'Waktu ujian habis. Jawaban terakhir yang tersimpan telah dikumpulkan.');
        }

        if ($attempt->status === 'Terkunci') {
            return view('ujian-siswa.locked', compact('attempt'));
        }

        $validated = $request->validate([
            'soal' => ['nullable', 'integer', 'min:1'],
        ]);
        $attempt->loadMissing(['jadwal.bankSoal', 'jawaban']);
        $questions = $this->examService->questionsForAttempt($attempt);
        $jawaban = $attempt->jawaban->keyBy('butir_soal_id');
        $questionsForView = $questions->map(fn ($question) => $this->examService->publicQuestion(
            $question,
            $attempt->jadwal,
            $attempt->id,
        ));
        $answersForView = $jawaban->map(fn (JawabanPeserta $answer) => [
            'jawaban' => $answer->jawaban_json,
            'is_ragu' => $answer->is_ragu,
        ])->all();
        $currentIndex = min(max((int) ($validated['soal'] ?? 1) - 1, 0), $questions->count() - 1);
        $deadline = $this->deadline($attempt);
        $minimalSelesaiPada = $attempt->mulai_pada
            ->copy()
            ->addMinutes($attempt->jadwal->minimal_selesai_menit);
        $focusLimitSeconds = (int) (PengaturanSistem::query()->value('batas_fokus_detik') ?: 10);

        return view('ujian-siswa.exam', compact(
            'attempt',
            'questions',
            'questionsForView',
            'answersForView',
            'currentIndex',
            'deadline',
            'minimalSelesaiPada',
            'focusLimitSeconds',
        ));
    }

    public function saveAnswer(Request $request, UjianPeserta $ujianPeserta): JsonResponse
    {
        $data = $request->validate([
            'butir_soal_id' => ['required', 'integer'],
            'jawaban' => ['nullable'],
            'is_ragu' => ['required', 'boolean'],
        ]);
        $result = DB::transaction(function () use ($request, $ujianPeserta, $data) {
            $attempt = $this->lockedParticipant($ujianPeserta, $request->user()->id);
            $state = $this->activeAttemptState($attempt);
            if ($state !== 'active') {
                return $state;
            }

            $questionId = (int) $data['butir_soal_id'];
            if (! in_array($questionId, $attempt->soal_terpilih_json ?? [], true)) {
                throw ValidationException::withMessages([
                    'butir_soal_id' => 'Soal ini tidak termasuk dalam sesi ujian Anda.',
                ]);
            }

            $question = ButirSoal::query()
                ->where('bank_soal_id', $attempt->jadwal->bank_soal_id)
                ->find($questionId);
            if (! $question) {
                throw ValidationException::withMessages([
                    'butir_soal_id' => 'Soal tidak lagi tersedia. Hubungi Proktor.',
                ]);
            }
            $answer = $this->examService->normalizeAnswer($question, $data['jawaban'] ?? null);
            $isFlagged = (bool) $data['is_ragu'];

            if ($answer === null && ! $isFlagged) {
                $attempt->jawaban()->where('butir_soal_id', $questionId)->delete();
            } else {
                $now = now();
                DB::table('jawaban_peserta')->upsert(
                    [[
                        'ujian_peserta_id' => $attempt->id,
                        'butir_soal_id' => $questionId,
                        'jawaban_json' => json_encode($answer ?? [], JSON_THROW_ON_ERROR),
                        'is_ragu' => $isFlagged,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]],
                    ['ujian_peserta_id', 'butir_soal_id'],
                    ['jawaban_json', 'is_ragu', 'updated_at'],
                );
            }

            $attempt->update(['heartbeat_terakhir' => now()]);

            return 'active';
        });

        return match ($result) {
            'locked' => response()->json(['status' => 'locked', 'message' => 'Sesi ujian terkunci. Hubungi Proktor.'], 423),
            'finished' => response()->json(['status' => 'finished', 'message' => 'Waktu ujian telah habis.'], 409),
            default => response()->json(['status' => 'saved', 'saved_at' => now()->toIso8601String()]),
        };
    }

    public function heartbeat(Request $request, UjianPeserta $ujianPeserta): JsonResponse
    {
        $state = DB::transaction(function () use ($request, $ujianPeserta) {
            $attempt = $this->lockedParticipant($ujianPeserta, $request->user()->id);
            $state = $this->activeAttemptState($attempt);
            if ($state === 'active') {
                $attempt->update(['heartbeat_terakhir' => now()]);
            }

            return $state;
        });

        return match ($state) {
            'locked' => response()->json(['status' => 'locked'], 423),
            'finished' => response()->json(['status' => 'finished'], 409),
            default => response()->json(['status' => 'active']),
        };
    }

    public function focusStart(Request $request, UjianPeserta $ujianPeserta): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $ujianPeserta) {
            $attempt = $this->lockedParticipant($ujianPeserta, $request->user()->id);
            if ($attempt->status !== 'Selesai' && ! $attempt->mulai_pada) {
                throw ValidationException::withMessages([
                    'ujian' => 'Sesi ujian belum dimulai.',
                ]);
            }
            $state = $this->activeAttemptState($attempt);
            if ($state !== 'active') {
                return $state;
            }

            if (! $attempt->fokus_hilang_pada) {
                $attempt->update([
                    'fokus_hilang_pada' => now(),
                    'heartbeat_terakhir' => now(),
                ]);
            }

            return 'active';
        });

        return match ($result) {
            'locked' => response()->json(['status' => 'locked'], 423),
            'finished' => response()->json(['status' => 'finished'], 409),
            default => response()->json([
                'status' => 'focus_lost',
                'seconds' => (int) (PengaturanSistem::query()->value('batas_fokus_detik') ?: 10),
            ]),
        };
    }

    public function focusCheck(Request $request, UjianPeserta $ujianPeserta): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'in:return,timer'],
            'hidden_ms' => ['nullable', 'integer', 'min:0', 'max:86400000'],
        ]);
        $result = DB::transaction(function () use ($request, $ujianPeserta, $data) {
            $attempt = $this->lockedParticipant($ujianPeserta, $request->user()->id);
            $state = $this->activeAttemptState($attempt);
            if ($state !== 'active') {
                return $state;
            }
            if (! $attempt->fokus_hilang_pada) {
                return 'active';
            }

            $focusElapsed = now()->getTimestamp() - $attempt->fokus_hilang_pada->getTimestamp();
            $focusLimit = (int) (PengaturanSistem::query()->value('batas_fokus_detik') ?: 10);
            // Return requests may arrive late while the student is already working again.
            $elapsed = $data['reason'] === 'return' && isset($data['hidden_ms'])
                ? $data['hidden_ms'] / 1000
                : $focusElapsed;
            if ($elapsed >= $focusLimit) {
                $this->lockForFocusLoss($attempt);

                return 'locked';
            }

            if ($data['reason'] === 'return') {
                $attempt->update([
                    'fokus_hilang_pada' => null,
                    'heartbeat_terakhir' => now(),
                ]);

                return 'active';
            }

            return max(0, $focusLimit - $focusElapsed);
        });

        return match (true) {
            $result === 'locked' => response()->json(['status' => 'locked'], 423),
            $result === 'finished' => response()->json(['status' => 'finished'], 409),
            is_int($result) => response()->json(['status' => 'warning', 'seconds_remaining' => $result]),
            default => response()->json(['status' => 'active']),
        };
    }

    public function submit(Request $request, UjianPeserta $ujianPeserta): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $ujianPeserta) {
            $attempt = $this->lockedParticipant($ujianPeserta, $request->user()->id, true);
            $state = $this->activeAttemptState($attempt);
            if ($state === 'finished') {
                return 'finished';
            }
            if ($state === 'locked') {
                return 'locked';
            }

            $deadlineReached = now()->gte($this->deadline($attempt));
            $minimumReached = now()->gte($attempt->mulai_pada->copy()->addMinutes($attempt->jadwal->minimal_selesai_menit));
            if (! $deadlineReached && ! $minimumReached) {
                throw ValidationException::withMessages([
                    'ujian' => 'Tombol selesai belum dapat digunakan karena waktu minimal pengerjaan belum terpenuhi.',
                ]);
            }
            $flaggedIds = $attempt->jawaban()->where('is_ragu', true)->pluck('butir_soal_id')->all();
            $flaggedPositions = array_keys(array_intersect($attempt->soal_terpilih_json ?? [], $flaggedIds));
            if ($flaggedPositions !== []) {
                $numbers = implode(', ', array_map(static fn (int $position): int => $position + 1, $flaggedPositions));
                throw ValidationException::withMessages([
                    'ragu' => "Hilangkan tanda ragu-ragu pada soal nomor {$numbers} sebelum mengumpulkan ujian.",
                ]);
            }

            $this->gradingService->finishAttempt($attempt);
            $this->logActivity('Sistem', 'Mengumpulkan jawaban ujian peserta '.$attempt->siswa->nama, 'success');

            return 'finished';
        });

        if ($result === 'locked') {
            return response()->json(['status' => 'locked', 'message' => 'Sesi terkunci. Hubungi Proktor sebelum mengumpulkan ujian.'], 423);
        }

        return response()->json(['status' => 'finished', 'redirect' => route('portal.student-exams.index')]);
    }

    private function participantForStudent(UjianPeserta $participant, int $studentId): UjianPeserta
    {
        abort_unless($participant->siswa_id === $studentId, 404);

        return $participant->load(['jadwal.bankSoal.mataPelajaran', 'jadwal.jenisUjian', 'jadwal.sesi']);
    }

    private function lockedParticipant(
        UjianPeserta $routeParticipant,
        int $studentId,
        bool $withStudent = false,
    ): UjianPeserta {
        $query = UjianPeserta::query()->with('jadwal');
        if ($withStudent) {
            $query->with('siswa');
        }

        $participant = $query
            ->lockForUpdate()
            ->findOrFail($routeParticipant->id);
        abort_unless($participant->siswa_id === $studentId, 404);

        return $participant;
    }

    private function activeAttemptState(UjianPeserta $attempt): string
    {
        if ($attempt->status === 'Selesai' || ! $attempt->mulai_pada) {
            return 'finished';
        }
        if (now()->gte($this->deadline($attempt))) {
            $this->finish($attempt);

            return 'finished';
        }
        if ($attempt->status === 'Terkunci') {
            return 'locked';
        }
        return 'active';
    }

    private function lockForFocusLoss(UjianPeserta $attempt): void
    {
        $attempt->update([
            'status' => 'Terkunci',
            'jumlah_pelanggaran' => $attempt->jumlah_pelanggaran + 1,
            'fokus_hilang_pada' => null,
        ]);
        $this->logActivity(
            'Sistem',
            'Mengunci sesi ujian peserta '.$attempt->siswa->nama.' karena focus-loss',
            'danger',
        );
    }

    private function finishAutomatically(int $participantId): void
    {
        $this->gradingService->finishPending(UjianPeserta::query()->whereKey($participantId));
    }

    private function finish(UjianPeserta $attempt): void
    {
        $this->gradingService->finishAttempt($attempt);
        $this->logActivity('Sistem', 'Mengumpulkan jawaban ujian peserta '.$attempt->siswa->nama.' karena waktu habis', 'info');
    }

    private function deadline(UjianPeserta $attempt): Carbon
    {
        return $this->gradingService->deadline($attempt);
    }

    private function logActivity(string $aktor, string $aksi, string $tipe): void
    {
        LogAktivitas::query()->create(compact('aktor', 'aksi', 'tipe'));
    }
}
