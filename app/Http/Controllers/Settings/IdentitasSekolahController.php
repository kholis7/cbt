<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\IdentitasSekolah;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class IdentitasSekolahController extends Controller
{
    private const IDENTITY_ID = 1;

    private const IMAGE_DIRECTORIES = [
        'logo' => 'identitas-sekolah/logo',
        'logo_tut_wuri' => 'identitas-sekolah/logo-tut-wuri',
        'ttd_kepsek' => 'identitas-sekolah/ttd-kepsek',
    ];

    public function edit(): View
    {
        $identitas = IdentitasSekolah::query()->find(self::IDENTITY_ID)
            ?? new IdentitasSekolah(['nama_sekolah' => 'SMKS YAPIIM INDRAMAYU']);

        $teachers = Pengguna::query()->where('peran', 'guru')->orderBy('nama')->get(['id', 'nama', 'nip']);

        return view('settings.school-identity', compact('identitas', 'teachers'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_sekolah' => ['required', 'string', 'max:255'],
            'npsn' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string'],
            'kota' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'tahun_ajaran' => ['nullable', 'string', 'max:20'],
            'semester' => ['nullable', 'in:Ganjil,Genap'],
            'nama_kepsek' => ['nullable', 'string', 'max:255'],
            'nip_kepsek' => ['nullable', 'string', 'max:255'],
            'nama_proktor' => ['nullable', 'string', 'max:255'],
            'wakasek_kurikulum_id' => ['nullable', 'integer', Rule::exists('pengguna', 'id')->where('peran', 'guru')],
            'id_server' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'logo_tut_wuri' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'ttd_kepsek' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $pathLama = [];
        $pathBaru = [];

        try {
            foreach (self::IMAGE_DIRECTORIES as $field => $directory) {
                if (! $request->hasFile($field)) {
                    continue;
                }

                $pathBaru[$field] = $this->storeImage($request, $field, $directory);
                $data[$field.'_path'] = $pathBaru[$field];
            }

            DB::transaction(function () use ($request, $data, &$pathLama) {
                $identitas = IdentitasSekolah::query()
                    ->lockForUpdate()
                    ->find(self::IDENTITY_ID);

                foreach (array_keys(self::IMAGE_DIRECTORIES) as $field) {
                    $pathLama[$field] = $identitas?->{$field.'_path'};
                }

                if (! $identitas) {
                    $identitas = new IdentitasSekolah;
                    $identitas->id = self::IDENTITY_ID;
                }

                $identitas->fill($data)->save();

                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Memperbarui identitas sekolah',
                    'tipe' => 'info',
                ]);
            });
        } catch (Throwable $exception) {
            foreach ($pathBaru as $path) {
                $this->deleteImage($path);
            }

            throw $exception;
        }

        foreach (array_keys(self::IMAGE_DIRECTORIES) as $field) {
            if (isset($pathBaru[$field]) && $pathLama[$field]) {
                $this->deleteImage($pathLama[$field]);
            }
        }

        return redirect()
            ->route('portal.settings.school-identity.edit')
            ->with('status', 'Identitas sekolah berhasil disimpan.');
    }

    private function storeImage(Request $request, string $field, string $directory): string
    {
        $path = $request->file($field)->store($directory, 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException("Berkas {$field} gagal disimpan ke disk public.");
        }

        return $path;
    }

    private function deleteImage(string $path): void
    {
        if (! Storage::disk('public')->delete($path)) {
            Log::warning('Berkas identitas sekolah gagal dihapus dari disk public.', ['path' => $path]);
        }
    }
}
