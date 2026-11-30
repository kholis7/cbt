<?php

namespace Tests\Feature;

use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_class_level_and_program_relations_use_the_defined_foreign_keys(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Uji',
            'username' => 'guru-relasi',
            'password' => 'kata-sandi-rahasia',
            'nip' => 'NIP-001',
            'level_akses' => 'Guru',
        ]);
        $level = Level::query()->create([
            'kode' => 'XII',
            'nama' => 'Kelas XII',
        ]);
        $kejuruan = Kejuruan::query()->create([
            'kode' => 'TKJ',
            'nama' => 'Teknik Komputer dan Jaringan',
            'kaprog_id' => $guru->id,
        ]);
        $kelas = Kelas::query()->create([
            'kode' => 'XII-TKJ-1',
            'nama' => 'XII TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
            'wali_kelas_id' => $guru->id,
        ]);
        $siswa = Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa Uji',
            'username' => 'siswa-relasi',
            'password' => 'kata-sandi-rahasia',
            'no_peserta' => 'YP-REL-001',
            'level_id' => $level->id,
            'kelas_id' => $kelas->id,
            'kejuruan_id' => $kejuruan->id,
        ]);

        $this->assertTrue($siswa->level->is($level));
        $this->assertTrue($siswa->kelas->is($kelas));
        $this->assertTrue($siswa->kejuruan->is($kejuruan));
        $this->assertTrue($kelas->waliKelas->is($guru));
        $this->assertTrue($kejuruan->kaprog->is($guru));
        $this->assertTrue($guru->kelasWali->contains($kelas));
    }
}
