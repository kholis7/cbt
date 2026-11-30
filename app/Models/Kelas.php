<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kelas extends Model
{
    protected $table = 'kelas';

    protected $fillable = [
        'kode',
        'nama',
        'level_id',
        'kejuruan_id',
        'wali_kelas_id',
    ];

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class, 'level_id');
    }

    public function kejuruan(): BelongsTo
    {
        return $this->belongsTo(Kejuruan::class, 'kejuruan_id');
    }

    public function waliKelas(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'wali_kelas_id');
    }

    public function siswa(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'kelas_id');
    }

    public function bankSoal(): BelongsToMany
    {
        return $this->belongsToMany(BankSoal::class, 'bank_soal_kelas', 'kelas_id', 'bank_soal_id');
    }
}
