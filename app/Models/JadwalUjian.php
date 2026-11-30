<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class JadwalUjian extends Model
{
    protected $table = 'jadwal_ujian';

    protected static function booted(): void
    {
        static::saving(function (JadwalUjian $jadwal) {
            if (! $jadwal->waktu_mulai || ! $jadwal->waktu_selesai) {
                return;
            }

            $waktuMulai = Carbon::parse($jadwal->waktu_mulai);
            $waktuSelesai = Carbon::parse($jadwal->waktu_selesai);

            if ($waktuSelesai->lessThanOrEqualTo($waktuMulai)) {
                throw new InvalidArgumentException('Waktu selesai harus setelah waktu mulai.');
            }

            $jadwal->lama_menit = (int) $waktuMulai->diffInMinutes($waktuSelesai);
        });
    }

    protected $fillable = [
        'bank_soal_id',
        'jenis_ujian_id',
        'sesi_id',
        'pengawas_id',
        'waktu_mulai',
        'waktu_selesai',
        'lama_menit',
        'minimal_selesai_menit',
        'batas_pelanggaran_detik',
        'kkm',
        'acak_soal',
        'acak_opsi',
        'pakai_token',
        'tampil_hasil',
        'izinkan_reset_login',
        'ulang_kkm',
        'status_aktif',
    ];

    protected function casts(): array
    {
        return [
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'lama_menit' => 'integer',
            'minimal_selesai_menit' => 'integer',
            'batas_pelanggaran_detik' => 'integer',
            'kkm' => 'decimal:2',
            'acak_soal' => 'boolean',
            'acak_opsi' => 'boolean',
            'pakai_token' => 'boolean',
            'tampil_hasil' => 'boolean',
            'izinkan_reset_login' => 'boolean',
            'ulang_kkm' => 'boolean',
            'status_aktif' => 'boolean',
        ];
    }

    public function bankSoal(): BelongsTo
    {
        return $this->belongsTo(BankSoal::class, 'bank_soal_id');
    }

    public function jenisUjian(): BelongsTo
    {
        return $this->belongsTo(JenisUjian::class, 'jenis_ujian_id');
    }

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiUjian::class, 'sesi_id');
    }

    public function pengawas(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengawas_id');
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(UjianPeserta::class, 'jadwal_id');
    }
}
