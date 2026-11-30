<?php

namespace Tests\Feature;

use App\Models\JenisUjian;
use App\Models\Kejuruan;
use App\Models\Level;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class MasterDataControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAs(Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Uji',
            'username' => 'admin-master-data',
            'password' => 'kata-sandi-rahasia',
            'level_akses' => 'Admin',
        ]));
    }

    public function test_admin_can_create_and_search_academic_programs_and_classes(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Uji',
            'username' => 'guru-master-data',
            'password' => 'kata-sandi-rahasia',
            'nip' => 'NIP-MASTER-1',
            'level_akses' => 'Guru',
        ]);
        $level = Level::query()->create(['kode' => 'XII', 'nama' => 'Kelas XII']);

        $this->post(route('portal.master-data.store', ['dataset' => 'kejuruan']), [
            'kode' => 'TKJ',
            'nama' => 'Teknik Komputer dan Jaringan',
            'kaprog_id' => $guru->id,
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'kejuruan']));

        $kejuruan = Kejuruan::query()->where('kode', 'TKJ')->firstOrFail();
        $this->assertSame($guru->id, $kejuruan->kaprog_id);

        $this->post(route('portal.master-data.store', ['dataset' => 'kelas']), [
            'kode' => 'XII-TKJ-1',
            'nama' => 'XII TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
            'wali_kelas_id' => $guru->id,
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'kelas']));

        $this->get(route('portal.master-data.index', [
            'dataset' => 'kelas',
            'cari' => 'XII-TKJ',
            'per_halaman' => 25,
        ]))->assertOk()->assertSee('XII TKJ 1')->assertSee('Teknik Komputer dan Jaringan');
    }

    public function test_admin_can_create_subject_room_and_session_records(): void
    {
        $this->post(route('portal.master-data.store', ['dataset' => 'mata-pelajaran']), [
            'kode_mapel' => 'MTK',
            'nama_mapel' => 'Matematika',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'mata-pelajaran']));

        $this->post(route('portal.master-data.store', ['dataset' => 'ruangan']), [
            'kode_ruang' => 'LAB-1',
            'nama_ruang' => 'Laboratorium 1',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'ruangan']));

        $this->post(route('portal.master-data.store', ['dataset' => 'sesi']), [
            'kode_sesi' => 'SESI-1',
            'nama_sesi' => 'Sesi 1',
            'status_aktif' => '1',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'sesi']));

        $this->assertDatabaseHas('mata_pelajaran', ['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika']);
        $this->assertDatabaseHas('ruangan', ['kode_ruang' => 'LAB-1', 'kapasitas' => 0]);
        $this->assertDatabaseHas('sesi_ujian', ['kode_sesi' => 'SESI-1', 'status_aktif' => true]);
    }

    public function test_only_one_exam_type_can_be_active_after_create_or_update(): void
    {
        $this->post(route('portal.master-data.store', ['dataset' => 'jenis-ujian']), [
            'kode' => 'PTS',
            'nama' => 'Penilaian Tengah Semester',
            'keterangan' => 'Ujian semester',
            'status_aktif' => '1',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'jenis-ujian']));

        $pts = JenisUjian::query()->where('kode', 'PTS')->firstOrFail();
        $this->post(route('portal.master-data.store', ['dataset' => 'jenis-ujian']), [
            'kode' => 'PAS',
            'nama' => 'Penilaian Akhir Semester',
            'keterangan' => '',
            'status_aktif' => '1',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'jenis-ujian']));

        $pas = JenisUjian::query()->where('kode', 'PAS')->firstOrFail();
        $this->assertFalse($pts->fresh()->status_aktif);
        $this->assertTrue($pas->status_aktif);

        $this->put(route('portal.master-data.update', ['dataset' => 'jenis-ujian', 'record' => $pts->id]), [
            'kode' => 'PTS',
            'nama' => 'Penilaian Tengah Semester',
            'keterangan' => '',
            'status_aktif' => '1',
        ])->assertRedirect(route('portal.master-data.index', ['dataset' => 'jenis-ujian']));

        $this->assertTrue($pts->fresh()->status_aktif);
        $this->assertFalse($pas->fresh()->status_aktif);
    }

    public function test_database_rejects_a_second_active_exam_type(): void
    {
        JenisUjian::query()->create([
            'kode' => 'UJIAN-1',
            'nama' => 'Ujian 1',
            'status_aktif' => true,
        ]);

        try {
            JenisUjian::query()->create([
                'kode' => 'UJIAN-2',
                'nama' => 'Ujian 2',
                'status_aktif' => true,
            ]);
            $this->fail('Database must enforce the single active exam type rule.');
        } catch (QueryException) {
            $this->assertSame(1, JenisUjian::query()->where('status_aktif', true)->count());
        }
    }

    public function test_create_forms_are_available_for_each_master_data_page(): void
    {
        foreach (['kejuruan', 'kelas', 'mata-pelajaran', 'ruangan', 'sesi', 'jenis-ujian'] as $dataset) {
            $this->get(route('portal.master-data.create', ['dataset' => $dataset]))->assertOk();
        }
    }
}
