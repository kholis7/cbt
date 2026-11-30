<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Level extends Model
{
    protected $table = 'level';

    protected $fillable = [
        'kode',
        'nama',
        'status_aktif',
    ];

    protected function casts(): array
    {
        return [
            'status_aktif' => 'boolean',
        ];
    }

    public function kelas(): HasMany
    {
        return $this->hasMany(Kelas::class, 'level_id');
    }

    public function pengguna(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'level_id');
    }
}
