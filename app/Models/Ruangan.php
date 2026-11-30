<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruangan extends Model
{
    protected $table = 'ruangan';

    protected $attributes = ['kapasitas' => 0];

    protected $fillable = [
        'kode_ruang',
        'nama_ruang',
        'kapasitas',
        'lokasi',
    ];

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'ruangan_id');
    }
}
