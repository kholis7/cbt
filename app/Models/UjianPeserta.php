<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UjianPeserta extends Model
{
    public const RESET_PROGRESS = [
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
    ];

    protected $table = 'ujian_peserta';

    public function scopeCompletedForTeacher(Builder $query, int $teacherId): Builder
    {
        return $query->where('status', 'Selesai')
            ->whereNotNull('selesai_pada')
            ->whereHas('jadwal.bankSoal', fn (Builder $bank) => $bank->where('guru_id', $teacherId));
    }

    protected $fillable = [
        'jadwal_id',
        'siswa_id',
        'mulai_pada',
        'selesai_pada',
        'soal_terpilih_json',
        'komposisi_nilai_json',
        'status',
        'jumlah_pelanggaran',
        'jumlah_benar',
        'jumlah_salah',
        'nilai_otomatis',
        'nilai_esai',
        'nilai_akhir',
        'heartbeat_terakhir',
        'fokus_hilang_pada',
    ];

    protected function casts(): array
    {
        return [
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
            'soal_terpilih_json' => 'array',
            'komposisi_nilai_json' => 'array',
            'jumlah_pelanggaran' => 'integer',
            'jumlah_benar' => 'integer',
            'jumlah_salah' => 'integer',
            'nilai_otomatis' => 'decimal:2',
            'nilai_esai' => 'decimal:2',
            'nilai_akhir' => 'decimal:2',
            'heartbeat_terakhir' => 'datetime',
            'fokus_hilang_pada' => 'datetime',
        ];
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(JadwalUjian::class, 'jadwal_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'siswa_id');
    }

    public function jawaban(): HasMany
    {
        return $this->hasMany(JawabanPeserta::class, 'ujian_peserta_id');
    }
}
