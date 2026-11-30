<?php

namespace App\Services;

use App\Models\Pengguna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

class StudentPhotoArchive
{
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function validName(string $name): bool
    {
        return preg_match('/\A[\p{L}\p{N}_-][\p{L}\p{N} _.()-]*\.[a-zA-Z]+\z/u', $name)
            && isset(self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))]);
    }

    public function read(?UploadedFile $file, ?array $names): array
    {
        if ($names === [] || ! $file) {
            return [];
        }
        $zip = new ZipArchive;
        if ($zip->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            $this->invalid('ZIP foto tidak dapat dibaca.');
        }
        try {
            $wanted = [];
            foreach ($names ?? [] as $name) {
                $wanted[mb_strtolower($name)] = $name;
            }
            $photos = [];
            $total = 0;
            if ($zip->numFiles > 4000) {
                $this->invalid('ZIP foto maksimal berisi 4.000 entri, termasuk folder dan file tambahan.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (! $entry) {
                    $this->invalid('Ada entri ZIP foto yang tidak dapat dibaca.');
                }
                $path = str_replace('\\', '/', $entry['name']);
                if (str_ends_with($path, '/')) {
                    continue;
                }
                // Match by basename and read bytes directly. Archive paths are never extracted.
                $parts = explode('/', $path);
                $name = end($parts);
                $key = mb_strtolower($name);
                if ($names === null ? ! self::validName($name) : ! isset($wanted[$key])) {
                    continue;
                }
                if (isset($photos[$key])) {
                    $this->invalid("Nama foto {$name} muncul lebih dari sekali di ZIP. Sisakan satu file dengan nama tersebut.");
                }
                if ($entry['size'] < 1 || $entry['size'] > 2097152) {
                    $this->invalid("Foto {$name} kosong atau melebihi batas 2 MB per foto.");
                }
                $total += $entry['size'];
                if ($total > 31457280) {
                    $this->invalid('Total foto yang dicocokkan melebihi 30 MB setelah dibaca dari ZIP.');
                }
                $bytes = $zip->getFromIndex($i, $entry['size'] + 1);
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $image = $bytes === false ? false : @getimagesizefromstring($bytes);
                if ($bytes === false || strlen($bytes) !== $entry['size'] || ($image['mime'] ?? null) !== self::TYPES[$extension]
                    || $image[0] > 6000 || $image[1] > 6000) {
                    $this->invalid("Foto {$name} tidak valid atau dimensinya melebihi 6000 piksel.");
                }
                $photos[$key] = [$extension, $bytes];
            }

            return $photos;
        } finally {
            $zip->close();
        }
    }

    public function staged(string $name): ?array
    {
        $disk = Storage::disk('local');
        $path = $this->stagedPath(mb_strtolower($name));
        $bytes = $disk->exists($path) ? $disk->get($path) : null;

        return $bytes === null ? null : [strtolower(pathinfo($name, PATHINFO_EXTENSION)), $bytes];
    }

    public function uploadStandalone(UploadedFile $file): array
    {
        $photos = $this->read($file, null);
        if ($photos === []) {
            $this->invalid('ZIP tidak berisi foto JPG, PNG, atau WebP yang dapat digunakan.');
        }
        foreach ($photos as $name => [, $bytes]) {
            if (! Storage::disk('local')->put($this->stagedPath($name), $bytes)) {
                throw new RuntimeException('Foto arsip gagal disimpan.');
            }
        }

        $disk = Storage::disk('public');
        $created = [];
        $replaced = [];
        try {
            $count = DB::transaction(function () use ($photos, $disk, &$created, &$replaced) {
                $count = 0;
                Pengguna::query()->where('peran', 'siswa')->whereNotNull('foto_nama_file')->lockForUpdate()
                    ->chunkById(200, function ($students) use ($photos, $disk, &$created, &$replaced, &$count) {
                        foreach ($students as $student) {
                            $photo = $photos[mb_strtolower($student->foto_nama_file)] ?? null;
                            if ($photo === null) {
                                continue;
                            }
                            [$extension, $bytes] = $photo;
                            $oldPath = $student->foto_path;
                            if ($oldPath && $disk->exists($oldPath)
                                && $disk->checksum($oldPath, ['checksum_algo' => 'sha256']) === hash('sha256', $bytes)) {
                                continue;
                            }
                            $path = 'foto-siswa/'.Str::uuid().'.'.$extension;
                            $created[] = $path;
                            if (! $disk->put($path, $bytes)) {
                                throw new RuntimeException('Foto siswa gagal dipasang.');
                            }
                            $student->update(['foto_path' => $path]);
                            if ($oldPath) {
                                $replaced[] = $oldPath;
                            }
                            $count++;
                        }
                    });

                return $count;
            });
        } catch (Throwable $error) {
            $disk->delete($created);
            throw $error;
        }
        foreach (array_unique($replaced) as $path) {
            if (preg_match('#\Afoto-siswa/[a-zA-Z0-9_.-]+\z#', $path) && ! Pengguna::query()->where('foto_path', $path)->exists()) {
                $disk->delete($path);
            }
        }

        return ['arsip' => count($photos), 'dipasang' => $count];
    }

    private function stagedPath(string $name): string
    {
        return 'impor-foto-siswa/'.hash('sha256', $name);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['foto_zip' => $message]);
    }
}
