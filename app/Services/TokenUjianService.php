<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\PengaturanSistem;
use App\Models\TokenUjian;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TokenUjianService
{
    private const LOCK_NAME = 'cbt:global-exam-token';

    public function activeToken(): TokenUjian
    {
        return $this->withLock(fn () => DB::transaction(function () {
            $tokens = TokenUjian::query()->lockForUpdate()->orderByDesc('id')->get();
            $token = $tokens->first();

            if ($token && $token->berlaku_sampai->isFuture()) {
                $tokens->skip(1)->each->delete();
                $code = $this->normalizeCode($token->kode_token);
                if ($token->kode_token !== $code) {
                    $token->update(['kode_token' => $code]);
                }

                return $token;
            }

            $token = $this->refreshToken($token);
            LogAktivitas::query()->create([
                'aktor' => 'Sistem',
                'aksi' => 'Memperbarui Global Token secara otomatis',
                'tipe' => 'info',
            ]);

            return $token;
        }));
    }

    public function matchesActiveToken(string $input): bool
    {
        return hash_equals($this->activeToken()->kode_token, $this->normalizeCode($input));
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[\s\p{Pd}\x{2212}]+/u', '', $code) ?? '');
    }

    public function refreshManually(string $aktor): TokenUjian
    {
        return $this->withLock(fn () => DB::transaction(function () use ($aktor) {
            $tokens = TokenUjian::query()->lockForUpdate()->orderByDesc('id')->get();
            $token = $this->refreshToken($tokens->first());
            $tokens->skip(1)->each->delete();

            LogAktivitas::query()->create([
                'aktor' => $aktor,
                'aksi' => 'Memperbarui Global Token secara manual',
                'tipe' => 'warning',
            ]);

            return $token;
        }));
    }

    private function refreshToken(?TokenUjian $token): TokenUjian
    {
        $durasiMenit = (int) (PengaturanSistem::query()->value('durasi_token_menit') ?: 15);
        $kodeToken = $this->generateUniqueCode();
        $token ??= new TokenUjian;
        $token->fill([
            'kode_token' => $kodeToken,
            'berlaku_sampai' => now()->addMinutes($durasiMenit),
        ])->save();

        return $token;
    }

    private function generateUniqueCode(): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = '';
            for ($index = 0; $index < 4; $index++) {
                $suffix .= $characters[random_int(0, strlen($characters) - 1)];
            }

            $code = 'YPM'.$suffix;
            if (! TokenUjian::query()->whereIn('kode_token', [$code, 'YPM-'.$suffix])->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Kode token unik tidak dapat dibuat setelah beberapa percobaan.');
    }

    private function withLock(callable $callback): mixed
    {
        return Cache::lock(self::LOCK_NAME, 10)->block(5, $callback);
    }
}
