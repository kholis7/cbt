<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankSoal extends Model
{
    protected $table = 'bank_soal';

    protected $fillable = [
        'kode_bank',
        'mapel_id',
        'guru_id',
        'opsi_pg',
        'status_aktif',
        'komposisi_json',
    ];

    protected function casts(): array
    {
        return [
            'opsi_pg' => 'integer',
            'status_aktif' => 'boolean',
            'komposisi_json' => 'array',
        ];
    }

    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'mapel_id');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'guru_id');
    }

    public function kejuruan(): BelongsToMany
    {
        return $this->belongsToMany(Kejuruan::class, 'bank_soal_kejuruan', 'bank_soal_id', 'kejuruan_id');
    }

    public function kelas(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'bank_soal_kelas', 'bank_soal_id', 'kelas_id');
    }

    public function butirSoal(): HasMany
    {
        return $this->hasMany(ButirSoal::class, 'bank_soal_id');
    }

    public function filePendukung(): HasMany
    {
        return $this->hasMany(FilePendukung::class, 'kode_bank', 'kode_bank');
    }

    public function jadwalUjian(): HasMany
    {
        return $this->hasMany(JadwalUjian::class, 'bank_soal_id');
    }
}
