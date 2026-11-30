<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengumuman extends Model
{
    protected $table = 'pengumuman';

    protected $fillable = [
        'judul',
        'isi',
        'prioritas',
        'penulis_id',
    ];

    public function penulis(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'penulis_id');
    }
}
