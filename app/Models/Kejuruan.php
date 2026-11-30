<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kejuruan extends Model
{
    protected $table = 'kejuruan';

    protected $fillable = [
        'kode',
        'nama',
        'kaprog_id',
    ];

    public function kaprog(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kaprog_id');
    }

    public function kelas(): HasMany
    {
        return $this->hasMany(Kelas::class, 'kejuruan_id');
    }

    public function bankSoal(): BelongsToMany
    {
        return $this->belongsToMany(BankSoal::class, 'bank_soal_kejuruan', 'kejuruan_id', 'bank_soal_id');
    }
}
