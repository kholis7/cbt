<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengaturanSistem extends Model
{
    protected $table = 'pengaturan_sistem';

    protected $fillable = [
        'batas_fokus_detik',
        'minimal_selesai_menit',
        'durasi_token_menit',
        'maks_gagal_login',
        'provider_ai',
    ];

    protected function casts(): array
    {
        return [
            'batas_fokus_detik' => 'integer',
            'minimal_selesai_menit' => 'integer',
            'durasi_token_menit' => 'integer',
            'maks_gagal_login' => 'integer',
        ];
    }
}
