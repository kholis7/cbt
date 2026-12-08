<?php

namespace App\Services;

use App\Models\BankSoal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class BankSoalMedia
{
    private const FORMATS = [
        'jpg' => ['image', 'image/jpeg'],
        'jpeg' => ['image', 'image/jpeg'],
        'png' => ['image', 'image/png'],
        'webp' => ['image', 'image/webp'],
        'gif' => ['image', 'image/gif'],
        'mp3' => ['audio', 'audio/mpeg'],
        'wav' => ['audio', 'audio/wav', 'audio/x-wav'],
        'ogg' => ['audio', 'audio/ogg', 'application/ogg'],
        'mp4' => ['video', 'video/mp4'],
        'webm' => ['video', 'video/webm'],
    ];

    public static function validName(string $name): bool
    {
        return mb_check_encoding($name, 'UTF-8') && strlen($name) <= 180
            && preg_match('/\A[\p{L}\p{N}_-][\p{L}\p{N} _.()-]*\.[a-zA-Z0-9]+\z/u', $name)
            && isset(self::FORMATS[strtolower(pathinfo($name, PATHINFO_EXTENSION))]);
    }

    public static function directory(int $bank): string
    {
        return "bank-soal/$bank/media";
    }

    private static function path(int $bank, string $name): string
    {
        return self::directory($bank).'/'.hash('sha256', mb_strtolower($name)).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function resolve(int $bank, ?string $name): ?array
    {
        if (! $name || ! self::validName($name)) {
            return null;
        }
        $path = self::path($bank, $name);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return [
            'name' => $name,
            'kind' => self::FORMATS[$extension][0],
            'url' => Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null,
        ];
    }

    public static function storeWordImage(int $bank, string $name, string $data, array &$stored): void
    {
        $path = self::path($bank, $name);
        $disk = Storage::disk('public');
        if ($disk->exists($path)) {
            if ($disk->checksum($path, ['checksum_algo' => 'sha256']) !== hash('sha256', $data)) {
                throw new RuntimeException('Isi gambar berbeda dari gambar yang sudah tersimpan.');
            }

            return;
        }
        $stored[] = $path;
        if (! $disk->put($path, $data)) {
            throw new RuntimeException('Gambar dari Word tidak dapat disimpan.');
        }
    }

    public function upload(BankSoal $bank, UploadedFile $file, array &$stored): int
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['media_zip' => 'ZIP tidak dapat dibaca.']);
        }
        $entries = [];
        $total = 0;
        $disk = Storage::disk('public');
        try {
            if ($zip->numFiles > 201) {
                $this->invalid('ZIP maksimal berisi 200 file dan satu folder media.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (! $entry) {
                    $this->invalid('Entri ZIP tidak dapat dibaca.');
                }
                if ($entry['name'] === 'media/') {
                    continue;
                }
                $name = str_starts_with($entry['name'], 'media/') ? substr($entry['name'], 6) : $entry['name'];
                if (! self::validName($name)) {
                    $this->invalid('ZIP hanya boleh berisi file media yang didukung, di root atau folder media/.');
                }
                $path = self::path($bank->id, $name);
                $total += $entry['size'];
                if ($entry['size'] < 1 || $entry['size'] > 20 * 1024 * 1024 || $total > 50 * 1024 * 1024 || isset($entries[$path])) {
                    $this->invalid('Nama file harus unik. Maksimal 20 MB per file dan 50 MB setelah diekstrak.');
                }
                $entries[$path] = [$i, $name, $entry['size']];
            }
            if ($entries === [] || count($entries) > 200) {
                $this->invalid('ZIP harus berisi 1 sampai 200 file media.');
            }
            foreach ($entries as $path => [$index, $name, $size]) {
                $data = $zip->getFromIndex($index, $size + 1);
                $format = self::FORMATS[strtolower(pathinfo($name, PATHINFO_EXTENSION))];
                if ($data === false || strlen($data) !== $size || ! in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($data), array_slice($format, 1), true)) {
                    $this->invalid("Isi file {$name} tidak cocok dengan format medianya.");
                }
                if ($disk->exists($path)) {
                    if (hash('sha256', $data) !== $disk->checksum($path, ['checksum_algo' => 'sha256'])) {
                        $this->invalid("File {$name} sudah ada dengan isi berbeda. Gunakan nama file baru.");
                    }

                    continue;
                }
                $stored[] = $path;
                if (! $disk->put($path, $data)) {
                    throw new RuntimeException('Media tidak dapat disimpan.');
                }
            }
        } finally {
            $zip->close();
        }

        return count($stored);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['media_zip' => $message]);
    }
}
