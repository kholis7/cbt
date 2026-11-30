<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentitasSekolah extends Model
{
    protected $table = 'identitas_sekolah';

    protected $fillable = [
        'nama_sekolah',
        'npsn',
        'alamat',
        'kota',
        'email',
        'tahun_ajaran',
        'semester',
        'nama_kepsek',
        'nip_kepsek',
        'nama_proktor',
        'id_server',
        'logo_path',
        'logo_tut_wuri_path',
        'ttd_kepsek_path',
    ];
}
