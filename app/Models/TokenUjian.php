<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TokenUjian extends Model
{
    protected $table = 'token_ujian';

    protected $fillable = [
        'kode_token',
        'berlaku_sampai',
    ];

    protected function casts(): array
    {
        return [
            'berlaku_sampai' => 'datetime',
        ];
    }
}
