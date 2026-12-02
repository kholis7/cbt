<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Pengguna extends Authenticatable
{
    use Notifiable;

    protected $table = 'pengguna';

    protected $fillable = [
        'peran',
        'nama',
        'username',
        'password',
        'password_tampil',
        'status_aktif',
        'gagal_login',
        'terkunci_sampai',
        'nip',
        'level_akses',
        'no_peserta',
        'level_id',
        'kelas_id',
        'kejuruan_id',
        'sesi_id',
        'ruangan_id',
        'id_server',
        'foto_path',
        'foto_nama_file',
    ];

    protected $hidden = [
        'password',
        'password_tampil',
        'remember_token',
        'active_login_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'password_tampil' => 'encrypted',
            'terkunci_sampai' => 'datetime',
            'active_login_expires_at' => 'datetime',
        ];
    }

    public function hasActiveLogin(): bool
    {
        return $this->active_login_token !== null && $this->active_login_expires_at?->isFuture() === true;
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class, 'level_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function kejuruan(): BelongsTo
    {
        return $this->belongsTo(Kejuruan::class, 'kejuruan_id');
    }

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiUjian::class, 'sesi_id');
    }

    public function ruangan(): BelongsTo
    {
        return $this->belongsTo(Ruangan::class, 'ruangan_id');
    }

    public function kelasWali(): HasMany
    {
        return $this->hasMany(Kelas::class, 'wali_kelas_id');
    }

    public function kejuruanKaprog(): HasMany
    {
        return $this->hasMany(Kejuruan::class, 'kaprog_id');
    }

    public function pengumumanDitulis(): HasMany
    {
        return $this->hasMany(Pengumuman::class, 'penulis_id');
    }

    public function bankSoalDibuat(): HasMany
    {
        return $this->hasMany(BankSoal::class, 'guru_id');
    }

    public function jadwalDiawasi(): HasMany
    {
        return $this->hasMany(JadwalUjian::class, 'pengawas_id');
    }

    public function ujianDiikuti(): HasMany
    {
        return $this->hasMany(UjianPeserta::class, 'siswa_id');
    }
}
