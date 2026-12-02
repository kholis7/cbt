<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentitasSekolah extends Model
{
    protected $table = 'identitas_sekolah';

    public function grantsCurriculumAccess(Pengguna $user): bool
    {
        return $user->peran === 'guru' && $user->status_aktif === 'Aktif'
            && $this->wakasek_kurikulum_id !== null
            && (int) $this->wakasek_kurikulum_id === (int) $user->id;
    }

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
        'wakasek_kurikulum_id',
        'id_server',
        'logo_path',
        'logo_tut_wuri_path',
        'ttd_kepsek_path',
    ];
}
