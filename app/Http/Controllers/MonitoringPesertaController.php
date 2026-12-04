<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MonitoringPesertaController extends Controller
{
    public function index(Request $request, PenilaianService $grading): View
    {
        $validated = $request->validate([
            'per_halaman' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);
        $perHalaman = (int) ($validated['per_halaman'] ?? 10);
        $grading->finishPending(UjianPeserta::query());
        $peserta = UjianPeserta::query()
            ->whereNotNull('mulai_pada')
            ->withCount('jawaban')
            ->with([
                'siswa.kelas',
                'jadwal.jenisUjian',
                'jadwal.sesi',
                'jadwal.bankSoal' => fn ($query) => $query->withCount('butirSoal')->with('mataPelajaran'),
            ])
            ->orderByRaw("CASE status WHEN 'Terkunci' THEN 0 WHEN 'Mengerjakan' THEN 1 ELSE 2 END")
            ->orderByDesc('heartbeat_terakhir')
            ->paginate($perHalaman)
            ->withQueryString();

        return view('monitoring-peserta.index', compact('peserta', 'perHalaman'));
    }

    public function studentLogins(Request $request): View
    {
        $validated = $request->validate(['cari_login' => ['nullable', 'string', 'max:100']]);
        $cariLogin = $validated['cari_login'] ?? null;
        $studentLogins = Pengguna::query()
            ->where('peran', 'siswa')
            ->with('kelas:id,nama')
            ->when($cariLogin !== null, fn (Builder $query) => $query->where(fn (Builder $student) => $student
                ->where('nama', 'like', "%{$cariLogin}%")
                ->orWhere('username', 'like', "%{$cariLogin}%")
                ->orWhere('no_peserta', 'like', "%{$cariLogin}%")))
            ->when($cariLogin === null, fn (Builder $query) => $query
                ->whereNotNull('active_login_token')->where('active_login_expires_at', '>', now()))
            ->orderBy('nama')->orderBy('id')
            ->paginate(20, pageName: 'login_page')->withQueryString();

        return view('monitoring-peserta.sesi-login', compact('studentLogins', 'cariLogin'));
    }

    public function unlock(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        DB::transaction(function () use ($request, $ujianPeserta) {
            $participant = UjianPeserta::query()->lockForUpdate()->findOrFail($ujianPeserta->id);
            $participant->loadMissing('siswa');
            if ($participant->status !== 'Terkunci' || ! $participant->mulai_pada || $participant->selesai_pada) {
                throw ValidationException::withMessages([
                    'sesi' => 'Hanya sesi yang sedang terkunci dan belum selesai yang dapat dibuka kembali.',
                ]);
            }

            $participant->update([
                'status' => 'Mengerjakan',
                'fokus_hilang_pada' => null,
            ]);
            $this->logActivity(
                $request,
                'Membuka kunci sesi ujian '.$participant->siswa->nama,
                'success',
            );
        });

        return redirect()->route('portal.monitoring.index')
            ->with('status', 'Kunci sesi peserta berhasil dibuka.');
    }

    public function endLogin(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        return $this->endStudentLogin($request, $ujianPeserta->siswa_id, fromExam: true);
    }

    public function endStudentLogin(Request $request, int $siswaId, bool $fromExam = false): RedirectResponse
    {
        DB::transaction(function () use ($request, $siswaId) {
            $siswa = Pengguna::query()->where('peran', 'siswa')->lockForUpdate()->findOrFail($siswaId);
            $siswa->forceFill([
                'active_login_token' => null,
                'active_login_expires_at' => null,
                'remember_token' => null,
            ])->save();

            $this->logActivity($request, 'Mengakhiri sesi login '.$siswa->nama, 'warning');
        });

        return redirect()->route($fromExam ? 'portal.monitoring.index' : 'portal.monitoring.students.index')
            ->with('status', 'Sesi login peserta diakhiri. Peserta dapat masuk lagi dan melanjutkan ujian dengan jawaban tersimpan.');
    }

    public function reset(Request $request, UjianPeserta $ujianPeserta): RedirectResponse
    {
        DB::transaction(function () use ($request, $ujianPeserta) {
            $participant = UjianPeserta::query()->lockForUpdate()->findOrFail($ujianPeserta->id);
            $participant->loadMissing('siswa');
            if (! $participant->mulai_pada) {
                throw ValidationException::withMessages([
                    'sesi' => 'Sesi belum dimulai sehingga tidak ada pengerjaan yang perlu direset.',
                ]);
            }

            $participant->jawaban()->delete();
            $participant->update(UjianPeserta::RESET_PROGRESS);
            $this->logActivity(
                $request,
                'Mereset sesi ujian '.$participant->siswa->nama.' beserta jawaban tersimpan',
                'warning',
            );
        });

        return redirect()->route('portal.monitoring.index')
            ->with('status', 'Sesi peserta berhasil direset. Jawaban dan nilai sebelumnya telah dihapus.');
    }

    private function logActivity(Request $request, string $aksi, string $tipe): void
    {
        LogAktivitas::query()->create([
            'aktor' => $request->user()->nama,
            'aksi' => $aksi,
            'tipe' => $tipe,
        ]);
    }
}
