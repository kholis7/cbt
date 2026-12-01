<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\UjianPeserta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MonitoringPesertaController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'per_halaman' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);
        $perHalaman = (int) ($validated['per_halaman'] ?? 10);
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
        DB::transaction(function () use ($request, $ujianPeserta) {
            $siswa = Pengguna::query()->where('peran', 'siswa')->lockForUpdate()->findOrFail($ujianPeserta->siswa_id);
            $siswa->forceFill([
                'active_login_token' => null,
                'active_login_expires_at' => null,
                'remember_token' => null,
            ])->save();

            $this->logActivity($request, 'Mengakhiri sesi login '.$siswa->nama, 'warning');
        });

        return redirect()->route('portal.monitoring.index')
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
            $participant->update([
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
