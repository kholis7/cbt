<?php

namespace App\Http\Controllers;

use App\Models\BankSoal;
use App\Models\JadwalUjian;
use App\Models\JenisUjian;
use App\Models\LogAktivitas;
use App\Models\PengaturanSistem;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use App\Services\TokenUjianService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JadwalUjianController extends Controller
{
    public function __construct(private readonly TokenUjianService $tokenService) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'per_halaman' => ['nullable', 'integer', 'in:10,20,25,100'],
        ]);
        $search = trim($validated['cari'] ?? '');
        $perHalaman = (int) ($validated['per_halaman'] ?? 10);
        $jadwal = JadwalUjian::query()
            ->with(['bankSoal.mataPelajaran', 'jenisUjian', 'sesi', 'pengawas'])
            ->withCount('peserta')
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->whereHas('bankSoal', function (Builder $bankQuery) use ($search) {
                    $bankQuery->where('kode_bank', 'like', '%'.$search.'%')
                        ->orWhereHas('mataPelajaran', fn (Builder $mapelQuery) => $mapelQuery->where('nama_mapel', 'like', '%'.$search.'%'));
                })->orWhereHas('jenisUjian', fn (Builder $jenisQuery) => $jenisQuery->where('nama', 'like', '%'.$search.'%'));
            })
            ->orderByRaw('CASE WHEN waktu_selesai <= ? THEN 1 ELSE 0 END', [now()])
            ->orderBy('waktu_mulai')
            ->orderBy('id')
            ->paginate($perHalaman)
            ->withQueryString();
        $token = $this->tokenService->activeToken();

        return view('jadwal-ujian.index', compact('jadwal', 'token', 'search', 'perHalaman'));
    }

    public function refreshToken(Request $request): RedirectResponse
    {
        $this->tokenService->refreshManually($request->user()->nama);

        return redirect()->route('portal.schedules.index')
            ->with('status', 'Global Token berhasil diperbarui.');
    }

    public function create(): View
    {
        $options = $this->formOptions();
        $sesiPertama = $options['sesi']->first(fn (SesiUjian $sesi) => preg_match(
            '/^sesi[\s_-]*0*1$/i',
            trim($sesi->kode_sesi),
        ) || preg_match('/^sesi\s+0*1$/i', trim($sesi->nama_sesi)));

        $schedule = new JadwalUjian([
            'jenis_ujian_id' => $options['jenisUjian']->firstWhere('status_aktif', true)?->id,
            'sesi_id' => $sesiPertama?->id,
            'waktu_mulai' => now()->addDay()->startOfHour(),
            'lama_menit' => 60,
            'minimal_selesai_menit' => (int) (PengaturanSistem::query()->value('minimal_selesai_menit') ?? 0),
            'kkm' => 75,
            'acak_soal' => true,
            'acak_opsi' => true,
            'pakai_token' => true,
            'tampil_hasil' => true,
            'izinkan_reset_login' => true,
            'status_aktif' => true,
        ]);

        return view('jadwal-ujian.form', [
            'schedule' => $schedule,
            'options' => $options,
            'batasFokusDetik' => $this->batasFokusDetik(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSchedule($request);
        $bankSoal = $this->validBankSoal((int) $data['bank_soal_id']);
        $siswaIds = $this->eligibleStudents($bankSoal, (int) $data['sesi_id']);

        if ($siswaIds->isEmpty()) {
            throw ValidationException::withMessages([
                'sesi_id' => 'Tidak ada siswa aktif pada sesi dan kelas sasaran bank soal ini.',
            ]);
        }

        DB::transaction(function () use ($request, $data, $bankSoal, $siswaIds) {
            $schedule = JadwalUjian::query()->create($data);
            $this->syncParticipants($schedule, $siswaIds);
            $this->logActivity($request, 'Membuat jadwal ujian '.$bankSoal->kode_bank, 'success');
        });

        return redirect()->route('portal.schedules.index')
            ->with('status', 'Jadwal ujian dan peserta berhasil dibuat.');
    }

    public function edit(JadwalUjian $schedule): View
    {
        $schedule->load('bankSoal');

        return view('jadwal-ujian.form', [
            'schedule' => $schedule,
            'options' => $this->formOptions($schedule),
            'batasFokusDetik' => $this->batasFokusDetik(),
        ]);
    }

    public function update(Request $request, JadwalUjian $schedule): RedirectResponse
    {
        $data = $this->validatedSchedule($request, $schedule);
        $bankSoal = $this->validBankSoal((int) $data['bank_soal_id'], $schedule);
        $siswaIds = $this->eligibleStudents($bankSoal, (int) $data['sesi_id']);

        if ($siswaIds->isEmpty()) {
            throw ValidationException::withMessages([
                'sesi_id' => 'Tidak ada siswa aktif pada sesi dan kelas sasaran bank soal ini.',
            ]);
        }

        DB::transaction(function () use ($request, $data, $schedule, $bankSoal, $siswaIds) {
            $lockedSchedule = JadwalUjian::query()->lockForUpdate()->findOrFail($schedule->id);
            $targetChanged = $lockedSchedule->bank_soal_id !== (int) $data['bank_soal_id']
                || $lockedSchedule->sesi_id !== (int) $data['sesi_id'];

            if ($targetChanged && $lockedSchedule->peserta()->where(function (Builder $query) {
                $query->whereNotNull('mulai_pada')->orWhereHas('jawaban');
            })->exists()) {
                throw ValidationException::withMessages([
                    'bank_soal_id' => 'Bank soal atau sesi tidak dapat diubah karena sudah ada peserta yang memulai ujian.',
                ]);
            }

            $lockedSchedule->update($data);
            $this->syncParticipants($lockedSchedule, $siswaIds);
            $this->logActivity($request, 'Memperbarui jadwal ujian '.$bankSoal->kode_bank, 'info');
        });

        return redirect()->route('portal.schedules.index')
            ->with('status', 'Jadwal ujian berhasil diperbarui.');
    }

    public function destroy(Request $request, JadwalUjian $schedule): RedirectResponse
    {
        DB::transaction(function () use ($request, $schedule) {
            $lockedSchedule = JadwalUjian::query()->lockForUpdate()->findOrFail($schedule->id);
            if ($lockedSchedule->peserta()->where(function (Builder $query) {
                $query->whereNotNull('mulai_pada')->orWhereHas('jawaban');
            })->exists()) {
                throw ValidationException::withMessages([
                    'jadwal' => 'Jadwal tidak dapat dihapus karena sudah memiliki riwayat pengerjaan ujian.',
                ]);
            }

            $lockedSchedule->peserta()->delete();
            $lockedSchedule->delete();
            $this->logActivity($request, 'Menghapus jadwal ujian #'.$lockedSchedule->id, 'warning');
        });

        return redirect()->route('portal.schedules.index')
            ->with('status', 'Jadwal ujian berhasil dihapus.');
    }

    public function participants(Request $request, JadwalUjian $schedule, PenilaianService $grading): View
    {
        $validated = $request->validate([
            'per_halaman' => ['nullable', 'integer', 'in:10,20,25,100'],
        ]);
        $perHalaman = (int) ($validated['per_halaman'] ?? 10);
        $grading->finishPending(UjianPeserta::query()->where('jadwal_id', $schedule->id));
        $expired = now()->gte($schedule->waktu_selesai);
        $schedule->load(['bankSoal.mataPelajaran', 'jenisUjian', 'sesi']);
        $peserta = $schedule->peserta()
            ->select('ujian_peserta.*')
            ->with('siswa.kelas')
            ->withCount([
                'jawaban as jawaban_benar_count' => fn (Builder $query) => $query->where('is_benar', true),
                'jawaban as jawaban_salah_count' => fn (Builder $query) => $query->where('is_benar', false),
                'jawaban',
            ])
            ->join('pengguna', 'ujian_peserta.siswa_id', '=', 'pengguna.id')
            ->leftJoin('kelas', 'pengguna.kelas_id', '=', 'kelas.id')
            ->when(! $expired, fn ($query) => $query->whereNotNull('ujian_peserta.mulai_pada')->where('ujian_peserta.status', 'Mengerjakan'))
            ->orderBy('kelas.nama')
            ->orderByRaw("CASE WHEN ujian_peserta.status = 'Selesai' THEN 0 ELSE 1 END")
            ->orderBy('pengguna.nama')->orderBy('ujian_peserta.id')
            ->paginate($perHalaman)
            ->withQueryString();

        return view('jadwal-ujian.peserta', compact('schedule', 'peserta', 'perHalaman', 'expired'));
    }

    public function finishParticipants(Request $request, JadwalUjian $schedule, PenilaianService $grading): RedirectResponse
    {
        $request->validate(['konfirmasi' => ['required', 'accepted']]);
        $count = $grading->finishPending(UjianPeserta::query()->where('jadwal_id', $schedule->id), $request->user()->nama);

        return redirect()->route('portal.schedules.participants', $schedule)
            ->with('status', "{$count} pengerjaan peserta diselesaikan dengan jawaban yang sudah tersimpan.");
    }

    private function validatedSchedule(Request $request, ?JadwalUjian $schedule = null): array
    {
        $data = $request->validate([
            'bank_soal_id' => ['required', 'integer', 'exists:bank_soal,id'],
            'jenis_ujian_id' => ['required', 'integer', 'exists:jenis_ujian,id'],
            'sesi_id' => ['required', 'integer', 'exists:sesi_ujian,id'],
            'pengawas_id' => ['nullable', 'integer', 'exists:pengguna,id'],
            'waktu_mulai' => ['required', 'date'],
            'lama_menit' => ['required', 'integer', 'min:1', 'max:65535'],
            'minimal_selesai_menit' => ['required', 'integer', 'min:0', 'max:65535'],
            'kkm' => ['required', 'numeric', 'min:0', 'max:100'],
            'acak_soal' => ['sometimes', 'boolean'],
            'acak_opsi' => ['sometimes', 'boolean'],
            'pakai_token' => ['sometimes', 'boolean'],
            'tampil_hasil' => ['sometimes', 'boolean'],
            'izinkan_reset_login' => ['sometimes', 'boolean'],
            'ulang_kkm' => ['sometimes', 'boolean'],
            'status_aktif' => ['required', 'boolean'],
        ]);

        $mulai = Carbon::parse($data['waktu_mulai']);
        $durasiMenit = (int) $data['lama_menit'];
        $selesai = $mulai->copy()->addMinutes($durasiMenit);
        if ((int) $data['minimal_selesai_menit'] > $durasiMenit) {
            throw ValidationException::withMessages([
                'minimal_selesai_menit' => 'Waktu minimal pengerjaan tidak boleh melebihi durasi ujian.',
            ]);
        }
        if (! JenisUjian::query()->whereKey($data['jenis_ujian_id'])
            ->where(function (Builder $query) use ($schedule) {
                $query->where('status_aktif', true);
                if ($schedule) {
                    $query->orWhere('id', $schedule->jenis_ujian_id);
                }
            })->exists()) {
            throw ValidationException::withMessages([
                'jenis_ujian_id' => 'Jenis ujian yang dipilih sedang tidak aktif.',
            ]);
        }
        if (! SesiUjian::query()->whereKey($data['sesi_id'])
            ->where(function (Builder $query) use ($schedule) {
                $query->where('status_aktif', true);
                if ($schedule) {
                    $query->orWhere('id', $schedule->sesi_id);
                }
            })->exists()) {
            throw ValidationException::withMessages([
                'sesi_id' => 'Sesi ujian yang dipilih sedang tidak aktif.',
            ]);
        }
        if ($data['pengawas_id'] && ! Pengguna::query()
            ->whereKey($data['pengawas_id'])
            ->where('peran', 'guru')
            ->where(function (Builder $query) use ($schedule) {
                $query->where('status_aktif', 'Aktif');
                if ($schedule?->pengawas_id) {
                    $query->orWhere('id', $schedule->pengawas_id);
                }
            })
            ->exists()) {
            throw ValidationException::withMessages([
                'pengawas_id' => 'Pengawas harus merupakan guru yang aktif.',
            ]);
        }

        foreach (['acak_soal', 'acak_opsi', 'pakai_token', 'tampil_hasil', 'izinkan_reset_login', 'ulang_kkm'] as $field) {
            $data[$field] = $request->boolean($field);
        }
        $data['waktu_mulai'] = $mulai;
        $data['waktu_selesai'] = $selesai;
        $data['lama_menit'] = $durasiMenit;
        $data['batas_pelanggaran_detik'] = $this->batasFokusDetik();

        return $data;
    }

    private function validBankSoal(int $bankSoalId, ?JadwalUjian $schedule = null): BankSoal
    {
        $bankSoal = BankSoal::query()->with('kelas')->findOrFail($bankSoalId);
        if (! $bankSoal->status_aktif && $schedule?->bank_soal_id !== $bankSoal->id) {
            throw ValidationException::withMessages([
                'bank_soal_id' => 'Bank soal harus aktif untuk dijadwalkan.',
            ]);
        }
        if ($bankSoal->kelas->isEmpty()) {
            throw ValidationException::withMessages([
                'bank_soal_id' => 'Bank soal belum memiliki sasaran kelas.',
            ]);
        }

        return $bankSoal;
    }

    private function eligibleStudents(BankSoal $bankSoal, int $sesiId)
    {
        return Pengguna::query()
            ->where('peran', 'siswa')
            ->where('status_aktif', 'Aktif')
            ->where('sesi_id', $sesiId)
            ->whereIn('kelas_id', $bankSoal->kelas->modelKeys())
            ->orderBy('id')
            ->pluck('id');
    }

    private function syncParticipants(JadwalUjian $schedule, $siswaIds): void
    {
        $schedule->peserta()
            ->whereNotIn('siswa_id', $siswaIds)
            ->whereNull('mulai_pada')
            ->whereDoesntHave('jawaban')
            ->delete();

        foreach ($siswaIds as $siswaId) {
            UjianPeserta::query()->firstOrCreate([
                'jadwal_id' => $schedule->id,
                'siswa_id' => $siswaId,
            ]);
        }
    }

    private function formOptions(?JadwalUjian $schedule = null): array
    {
        $bankSoal = BankSoal::query()
            ->with(['mataPelajaran', 'kelas'])
            ->withCount('butirSoal')
            ->where(function (Builder $query) use ($schedule) {
                $query->where('status_aktif', true);
                if ($schedule) {
                    $query->orWhere('id', $schedule->bank_soal_id);
                }
            })
            ->when($schedule === null, fn (Builder $query) => $query
                ->withExists('jadwalUjian')
                ->orderBy('jadwal_ujian_exists'))
            ->orderBy('kode_bank')
            ->get();

        $sesi = SesiUjian::query()
            ->where(function (Builder $query) use ($schedule) {
                $query->where('status_aktif', true);
                if ($schedule) {
                    $query->orWhere('id', $schedule->sesi_id);
                }
            })
            ->orderBy('kode_sesi')
            ->get();

        return [
            'bankSoal' => $bankSoal,
            'jenisUjian' => JenisUjian::query()->orderByDesc('status_aktif')->orderBy('nama')->get(),
            'sesi' => $sesi,
            'pengawas' => Pengguna::query()
                ->where('peran', 'guru')
                ->where(function (Builder $query) use ($schedule) {
                    $query->where('status_aktif', 'Aktif');
                    if ($schedule?->pengawas_id) {
                        $query->orWhere('id', $schedule->pengawas_id);
                    }
                })
                ->orderBy('nama')
                ->get(),
        ];
    }

    private function batasFokusDetik(): int
    {
        return (int) (PengaturanSistem::query()->value('batas_fokus_detik') ?: 10);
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
