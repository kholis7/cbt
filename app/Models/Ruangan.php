<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruangan extends Model
{
    protected $table = 'ruangan';

    public const DEFAULT_DENAH_SIZE = 6;

    public const MAX_DENAH_COLUMNS = 7;

    public const MAX_DENAH_ROWS = 6;

    protected $attributes = [
        'kapasitas' => 0,
        'denah_kolom' => self::DEFAULT_DENAH_SIZE,
        'denah_baris' => self::DEFAULT_DENAH_SIZE,
    ];

    protected $fillable = [
        'kode_ruang',
        'nama_ruang',
        'kapasitas',
        'lokasi',
        'denah_kolom',
        'denah_baris',
    ];

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'denah_kolom' => 'integer',
            'denah_baris' => 'integer',
        ];
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'ruangan_id');
    }
}
