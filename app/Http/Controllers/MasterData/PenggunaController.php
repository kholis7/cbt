<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use App\Services\StudentExamHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class PenggunaController extends Controller
{
    public function index(Request $request, string $peran): Response
    {
        $this->ensurePeran($peran);
        $filters = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'per_halaman' => ['nullable', Rule::in([10, 25, 50, 100])],
        ]);
        $cari = $filters['cari'] ?? null;
        $perHalaman = (int) ($filters['per_halaman'] ?? 10);

        $query = $this->queryPeran($peran);

        if ($peran === 'siswa') {
            $query->with(['level', 'kelas', 'kejuruan', 'sesi', 'ruangan'])
                ->when($cari, function (Builder $query, string $cari) {
                    $query->where(function (Builder $query) use ($cari) {
                        $query->where('nama', 'like', "%{$cari}%")
                            ->orWhere('username', 'like', "%{$cari}%")
                            ->orWhere('no_peserta', 'like', "%{$cari}%")
                            ->orWhere('id_server', 'like', "%{$cari}%")
                            ->orWhereHas('kelas', fn (Builder $kelas) => $kelas->where('nama', 'like', "%{$cari}%"))
                            ->orWhereHas('kejuruan', fn (Builder $kejuruan) => $kejuruan->where('nama', 'like', "%{$cari}%"));
                    });
                });
        } else {
            $query->when($cari, function (Builder $query, string $cari) {
                $query->where(function (Builder $query) use ($cari) {
                    $query->where('nama', 'like', "%{$cari}%")
                        ->orWhere('username', 'like', "%{$cari}%")
                        ->orWhere('nip', 'like', "%{$cari}%");
                });
            });
        }

        $pengguna = $query->orderBy('nama')->paginate($perHalaman)->withQueryString();

        return response()->view('master-data.pengguna.index', compact('peran', 'pengguna', 'cari', 'perHalaman'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function create(string $peran): View
    {
        $this->ensurePeran($peran);

        return view('master-data.pengguna.form', [
            'peran' => $peran,
            'user' => new Pengguna([
                'status_aktif' => 'Aktif',
                'level_akses' => $peran === 'guru' ? 'Guru' : null,
            ]),
            'options' => $this->options($peran),
        ]);
    }

    public function store(Request $request, string $peran): RedirectResponse
    {
        $this->ensurePeran($peran);
        $data = $this->validatedData($request, $peran);
        $foto = $data['foto'] ?? null;
        unset($data['foto']);
        $fotoPath = null;

        if ($peran === 'siswa') {
            $kelas = Kelas::query()->findOrFail($data['kelas_id']);
            $data['peran'] = 'siswa';
            $data['level_id'] = $kelas->level_id;
            $data['kejuruan_id'] = $kelas->kejuruan_id;
            $fotoPath = $this->storePhoto($foto);
            $data['foto_path'] = $fotoPath;
        } else {
            $data['peran'] = $data['level_akses'] === 'Admin' ? 'admin' : 'guru';
            $data['status_aktif'] = 'Aktif';
        }

        try {
            DB::transaction(function () use ($request, $data, $peran) {
                $record = Pengguna::query()->create($data);
                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Menambahkan data '.($peran === 'siswa' ? 'siswa ' : 'guru/admin ').$record->nama,
                    'tipe' => 'success',
                ]);
            });
        } catch (Throwable $exception) {
            if ($fotoPath) {
                $this->deletePhoto($fotoPath);
            }

            throw $exception;
        }

        return redirect()
            ->route('portal.master-data.pengguna.index', ['peran' => $peran])
            ->with('status', 'Data '.($peran === 'siswa' ? 'siswa' : 'guru').' berhasil ditambahkan.');
    }

    public function edit(string $peran, int $user): View
    {
        $this->ensurePeran($peran);

        return view('master-data.pengguna.form', [
            'peran' => $peran,
            'user' => $this->queryPeran($peran)->findOrFail($user),
            'options' => $this->options($peran),
        ]);
    }

    public function update(Request $request, string $peran, int $user): RedirectResponse
    {
        $this->ensurePeran($peran);
        $record = $this->queryPeran($peran)->findOrFail($user);
        $data = $this->validatedData($request, $peran, $record);
        $foto = $data['foto'] ?? null;
        unset($data['foto']);
        $fotoBaru = null;

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        if ($peran === 'siswa') {
            $kelas = Kelas::query()->findOrFail($data['kelas_id']);
            $data['level_id'] = $kelas->level_id;
            $data['kejuruan_id'] = $kelas->kejuruan_id;
            if ($foto) {
                $fotoBaru = $this->storePhoto($foto);
                $data['foto_path'] = $fotoBaru;
            }
        } else {
            $data['peran'] = $data['level_akses'] === 'Admin' ? 'admin' : 'guru';
        }

        $fotoLama = $record->foto_path;
        try {
            DB::transaction(function () use ($request, $record, $data, $peran) {
                $record->update($data);
                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Memperbarui data '.($peran === 'siswa' ? 'siswa ' : 'guru/admin ').$record->nama,
                    'tipe' => 'info',
                ]);
            });
        } catch (Throwable $exception) {
            if ($fotoBaru) {
                $this->deletePhoto($fotoBaru);
            }

            throw $exception;
        }

        if ($foto && $fotoLama) {
            $this->deletePhoto($fotoLama);
        }

        return redirect()
            ->route('portal.master-data.pengguna.index', ['peran' => $peran])
            ->with('status', 'Data '.($peran === 'siswa' ? 'siswa' : 'guru').' berhasil diperbarui.');
    }

    public function endLogin(Request $request, string $peran, int $user): RedirectResponse
    {
        abort_unless($peran === 'guru', 404);

        $ended = DB::transaction(function () use ($request, $user) {
            $teacher = Pengguna::query()->where('peran', 'guru')->lockForUpdate()->findOrFail($user);
            if (! $teacher->hasActiveLogin()) {
                return false;
            }

            $teacher->forceFill([
                'active_login_token' => null,
                'active_login_expires_at' => null,
                'remember_token' => null,
            ])->save();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Mengakhiri sesi login guru '.$teacher->nama,
                'tipe' => 'warning',
            ]);

            return true;
        });

        return back()->with('status', $ended
            ? 'Sesi login guru diakhiri. Guru dapat masuk kembali.'
            : 'Guru ini tidak memiliki sesi login aktif.');
    }

    public function destroy(Request $request, string $peran, int $user): RedirectResponse
    {
        $this->ensurePeran($peran);
        $record = $this->queryPeran($peran)->findOrFail($user);

        if ($record->is($request->user())) {
            return back()->withErrors(['hapus' => 'Akun yang sedang digunakan tidak dapat dihapus.']);
        }

        if ($record->bankSoalDibuat()->exists()) {
            return back()->withErrors(['hapus' => 'Pengguna yang memiliki bank soal tidak dapat dihapus.']);
        }

        if ($record->peran === 'admin' && $record->status_aktif === 'Aktif') {
            $adminAktifLain = Pengguna::query()
                ->where('peran', 'admin')
                ->where('status_aktif', 'Aktif')
                ->whereKeyNot($record->getKey())
                ->exists();

            if (! $adminAktifLain) {
                return back()->withErrors(['hapus' => 'Admin aktif terakhir tidak dapat dihapus.']);
            }
        }

        $fotoPath = $record->foto_path;
        DB::transaction(function () use ($request, $record, $peran) {
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
            $attempts = 0;
            if ($peran === 'siswa' && $record->ujianDiikuti()->exists()) {
                if (! $request->boolean('hapus_riwayat')) {
                    throw ValidationException::withMessages(['hapus' => 'Konfirmasi penghapusan riwayat ujian siswa terlebih dahulu.']);
                }
                $attempts = StudentExamHistory::deleteFor(collect([$record->id]));
            }
            $nama = $record->nama;
            $record->delete();
            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menghapus data '.($peran === 'siswa' ? 'siswa ' : 'guru/admin ').$nama
                    .($attempts ? " beserta {$attempts} riwayat ujian" : ''),
                'tipe' => 'warning',
            ]);
        });

        if ($fotoPath) {
            $this->deletePhoto($fotoPath);
        }

        return redirect()
            ->route('portal.master-data.pengguna.index', ['peran' => $peran])
            ->with('status', 'Data '.($peran === 'siswa' ? 'siswa' : 'guru').' berhasil dihapus.');
    }

    private function validatedData(Request $request, string $peran, ?Pengguna $record = null): array
    {
        $passwordRules = $record
            ? ['nullable', 'string', 'min:8']
            : ['required', 'string', 'min:8'];
        $unique = fn (string $column) => Rule::unique('pengguna', $column)->ignore($record?->getKey());

        if ($peran === 'guru') {
            return $request->validate([
                'nip' => ['required', 'string', 'max:255', $unique('nip')],
                'nama' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'max:255', $unique('username')],
                'level_akses' => ['required', Rule::in(['Admin', 'Guru'])],
                'password' => $passwordRules,
            ]);
        }

        $data = $request->validate([
            'no_peserta' => ['required', 'string', 'max:255', $unique('no_peserta')],
            'nama' => ['required', 'string', 'max:255'],
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'sesi_id' => ['required', 'integer', 'exists:sesi_ujian,id'],
            'ruangan_id' => ['required', 'integer', 'exists:ruangan,id'],
            'username' => ['required', 'string', 'max:255', $unique('username')],
            'password' => $passwordRules,
            'id_server' => ['nullable', 'string', 'max:255'],
            'status_aktif' => ['required', Rule::in(['Aktif', 'Tidak Aktif'])],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'password_tampil' => ['nullable', 'string', 'max:72'],
        ]);
        $visible = $data['password_tampil'] ?? null;
        $newPassword = $data['password'] ?? null;
        if ($visible !== null && ($newPassword !== null
            ? ! hash_equals($newPassword, $visible)
            : ! ($record && Hash::check($visible, $record->password)))) {
            throw ValidationException::withMessages(['password_tampil' => 'Password Tampil harus sama dengan kata sandi login siswa.']);
        }
        if ($visible === null && $newPassword !== null && $record?->getRawOriginal('password_tampil') !== null) {
            $data['password_tampil'] = $newPassword;
        } elseif ($visible === null) {
            unset($data['password_tampil']);
        }

        return $data;
    }

    private function queryPeran(string $peran): Builder
    {
        $query = Pengguna::query();

        if ($peran === 'guru') {
            return $query->whereIn('peran', ['admin', 'guru']);
        }

        return $query->where('peran', 'siswa');
    }

    private function options(string $peran): array
    {
        if ($peran !== 'siswa') {
            return [];
        }

        return [
            'kelas' => Kelas::query()->with(['level', 'kejuruan'])->orderBy('nama')->get(),
            'sesi' => SesiUjian::query()->where('status_aktif', true)->orderBy('nama_sesi')->get(),
            'ruangan' => Ruangan::query()->orderBy('nama_ruang')->get(),
        ];
    }

    private function ensurePeran(string $peran): void
    {
        abort_unless(in_array($peran, ['guru', 'siswa'], true), 404);
    }

    private function storePhoto(?UploadedFile $foto): ?string
    {
        if (! $foto) {
            return null;
        }

        $path = $foto->store('foto-siswa', 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Foto siswa gagal disimpan ke disk public.');
        }

        return $path;
    }

    private function deletePhoto(string $path): void
    {
        if (! Storage::disk('public')->delete($path)) {
            Log::warning('Foto siswa gagal dihapus dari disk public.', ['path' => $path]);
        }
    }
}
