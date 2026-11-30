<?php

namespace Tests\Feature;

use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataLevelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_create_update_search_and_delete_levels(): void
    {
        $this->actingAs($this->createPengguna('admin', 'admin-level'));

        $this->post(route('portal.master-data.levels.store'), [
            'kode' => 'X',
            'nama' => 'Kelas Sepuluh',
            'status_aktif' => '1',
        ])->assertRedirect(route('portal.master-data.levels.index'));

        $level = Level::query()->where('kode', 'X')->firstOrFail();

        $this->get(route('portal.master-data.levels.index', [
            'cari' => 'Sepuluh',
            'per_halaman' => 25,
        ]))->assertOk()->assertSee('Kelas Sepuluh');

        $this->put(route('portal.master-data.levels.update', $level), [
            'kode' => 'X-1',
            'nama' => 'Kelas X',
            'status_aktif' => '0',
        ])->assertRedirect(route('portal.master-data.levels.index'));

        $this->assertDatabaseHas('level', [
            'id' => $level->id,
            'kode' => 'X-1',
            'nama' => 'Kelas X',
            'status_aktif' => false,
        ]);

        $this->delete(route('portal.master-data.levels.destroy', $level))
            ->assertRedirect(route('portal.master-data.levels.index'));
        $this->assertDatabaseMissing('level', ['id' => $level->id]);
    }

    public function test_level_in_use_cannot_be_deleted(): void
    {
        $this->actingAs($this->createPengguna('admin', 'admin-level-use'));
        $level = Level::query()->create(['kode' => 'XI', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ', 'nama' => 'TKJ']);
        Kelas::query()->create([
            'kode' => 'XI-TKJ-1',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);

        $this->from(route('portal.master-data.levels.index'))
            ->delete(route('portal.master-data.levels.destroy', $level))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('level', ['id' => $level->id]);
    }

    public function test_non_admin_cannot_open_level_management(): void
    {
        $this->actingAs($this->createPengguna('guru', 'guru-level'));

        $this->get(route('portal.master-data.levels.index'))->assertForbidden();
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' Uji',
            'username' => $username,
            'password' => 'kata-sandi-rahasia',
            'level_akses' => $peran === 'admin' ? 'Admin' : 'Guru',
        ]);
    }
}
