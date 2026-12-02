<?php

namespace Tests\Feature;

use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class MasterDataPenggunaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Kelas $kelas;

    private SesiUjian $sesi;

    private Ruangan $ruangan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');

        $this->admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Pengguna',
            'username' => 'admin-pengguna',
            'password' => 'kata-sandi-rahasia',
            'level_akses' => 'Admin',
        ]);
        $level = Level::query()->create(['kode' => 'XII', 'nama' => 'Kelas XII']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ', 'nama' => 'Teknik Komputer dan Jaringan']);
        $this->kelas = Kelas::query()->create([
            'kode' => 'XII-TKJ-1',
            'nama' => 'XII TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $this->sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-1',
            'nama_sesi' => 'Sesi 1',
            'status_aktif' => true,
        ]);
        $this->ruangan = Ruangan::query()->create([
            'kode_ruang' => 'LAB-1',
            'nama_ruang' => 'Laboratorium 1',
            'kapasitas' => 30,
        ]);

        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_search_and_update_teacher_without_exposing_password(): void
    {
        $this->post(route('portal.master-data.pengguna.store', ['peran' => 'guru']), [
            'nip' => 'NIP-12345',
            'nama' => 'Dewi Lestari, S.Pd',
            'username' => 'dewi-guru',
            'level_akses' => 'Guru',
            'password' => 'kata-sandi-guru',
        ])->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'guru']));

        $guru = Pengguna::query()->where('username', 'dewi-guru')->firstOrFail();
        $this->assertSame('guru', $guru->peran);
        $this->assertSame('Guru', $guru->level_akses);
        $this->assertTrue(Hash::check('kata-sandi-guru', $guru->password));

        $this->get(route('portal.master-data.pengguna.index', [
            'peran' => 'guru',
            'cari' => 'NIP-12345',
            'per_halaman' => 25,
        ]))->assertOk()
            ->assertSee('Dewi Lestari, S.Pd')
            ->assertSee('NIP-12345');

        $this->put(route('portal.master-data.pengguna.update', ['peran' => 'guru', 'user' => $guru->id]), [
            'nip' => 'NIP-12345',
            'nama' => 'Dewi Lestari',
            'username' => 'dewi-guru',
            'level_akses' => 'Admin',
            'password' => '',
        ])->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'guru']));

        $guru->refresh();
        $this->assertSame('admin', $guru->peran);
        $this->assertTrue(Hash::check('kata-sandi-guru', $guru->password));
    }

    public function test_admin_can_create_and_update_student_with_hashed_password_and_photo(): void
    {
        $this->post(route('portal.master-data.pengguna.store', ['peran' => 'siswa']), [
            'no_peserta' => 'YP-SISWA-001',
            'nama' => 'Ahmad Fauzan',
            'kelas_id' => $this->kelas->id,
            'sesi_id' => $this->sesi->id,
            'ruangan_id' => $this->ruangan->id,
            'username' => '20260101',
            'password' => 'kata-sandi-siswa',
            'password_tampil' => 'kata-sandi-siswa',
            'id_server' => 'SRV-YAPIIM-01',
            'status_aktif' => 'Aktif',
            'foto' => UploadedFile::fake()->image('foto-siswa.jpg', 120, 160),
        ])->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'siswa']));

        $siswa = Pengguna::query()->where('username', '20260101')->firstOrFail();
        $fotoLama = $siswa->foto_path;

        $this->assertSame('siswa', $siswa->peran);
        $this->assertSame($this->kelas->level_id, $siswa->level_id);
        $this->assertSame($this->kelas->kejuruan_id, $siswa->kejuruan_id);
        $this->assertTrue(Hash::check('kata-sandi-siswa', $siswa->password));
        $this->assertSame('kata-sandi-siswa', $siswa->password_tampil);
        $this->assertNotEmpty($fotoLama);
        Storage::disk('public')->assertExists($fotoLama);

        $this->get(route('portal.master-data.pengguna.index', ['peran' => 'siswa']))
            ->assertOk()
            ->assertSee('Ahmad Fauzan')
            ->assertSee('kata-sandi-siswa')
            ->assertDontSee($siswa->password)
            ->assertSee('YP-SISWA-001')
            ->assertSeeInOrder(array_map(fn ($label) => '>'.$label.'</th>', [
                'No', 'No. Peserta', 'Nama', 'Kelas', 'Sesi', 'Ruang', 'Username', 'Password Tampil', 'Foto Peserta', 'Server', 'Status', 'Opsi',
            ]), false);

        $this->put(route('portal.master-data.pengguna.update', ['peran' => 'siswa', 'user' => $siswa->id]), [
            'no_peserta' => 'YP-SISWA-001',
            'nama' => 'Ahmad Fauzan Updated',
            'kelas_id' => $this->kelas->id,
            'sesi_id' => $this->sesi->id,
            'ruangan_id' => $this->ruangan->id,
            'username' => '20260101',
            'password' => 'kata-sandi-baru',
            'id_server' => 'SRV-02',
            'status_aktif' => 'Tidak Aktif',
        ])->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'siswa']));

        $siswa->refresh();
        $this->assertSame('Tidak Aktif', $siswa->status_aktif);
        $this->assertTrue(Hash::check('kata-sandi-baru', $siswa->password));
        $this->assertSame('kata-sandi-baru', $siswa->password_tampil);
        $this->assertSame($fotoLama, $siswa->foto_path);
        Storage::disk('public')->assertExists($fotoLama);

        $this->delete(route('portal.master-data.pengguna.destroy', ['peran' => 'siswa', 'user' => $siswa->id]))
            ->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'siswa']));
        $this->assertDatabaseMissing('pengguna', ['id' => $siswa->id]);
        Storage::disk('public')->assertMissing($fotoLama);
    }

    public function test_student_creation_requires_valid_master_data_and_unique_identifiers(): void
    {
        $response = $this->from(route('portal.master-data.pengguna.create', ['peran' => 'siswa']))
            ->post(route('portal.master-data.pengguna.store', ['peran' => 'siswa']), [
                'no_peserta' => 'YP-INVALID',
                'nama' => 'Siswa Invalid',
                'kelas_id' => 999,
                'sesi_id' => $this->sesi->id,
                'ruangan_id' => $this->ruangan->id,
                'username' => 'siswa-invalid',
                'password' => 'kata-sandi-siswa',
                'status_aktif' => 'Aktif',
            ]);

        $response->assertSessionHasErrors('kelas_id');
        $this->assertDatabaseMissing('pengguna', ['username' => 'siswa-invalid']);
    }

    public function test_clear_data_requires_confirmation_and_rolls_back_if_a_category_is_in_use(): void
    {
        $teacher = Pengguna::create(['peran' => 'guru', 'nama' => 'Guru Tes', 'username' => 'guru-clear', 'password' => 'kata-sandi-guru']);
        $student = Pengguna::create(['peran' => 'siswa', 'nama' => 'Siswa Tes', 'username' => 'siswa-clear', 'password' => 'kata-sandi-siswa', 'ruangan_id' => $this->ruangan->id]);
        $url = route('portal.settings.clear-data.store');
        $page = route('portal.settings.clear-data.index');
        $confirmation = ['konfirmasi' => 'KOSONGKAN', 'konfirmasi_password' => 'kata-sandi-rahasia'];
        $this->actingAs($student)->get($page)->assertForbidden();
        $this->actingAs($student)->post($url, $confirmation + ['kategori' => ['guru']])->assertForbidden();
        $this->actingAs($this->admin)->get(route('portal.settings.system.edit'))
            ->assertOk()->assertSee($page)->assertDontSee('Proses Pengosongan Data');
        $this->get($page)->assertOk()
            ->assertSee('type="submit" class="w-full cursor-pointer rounded-lg bg-red-600', false)
            ->assertSee('Proses Pengosongan Data');
        $this->from($page)->post($url, ['kategori' => ['guru']])
            ->assertRedirect($page)->assertSessionHasErrorsIn('kosongkan', 'konfirmasi');
        $this->post($url, $confirmation + ['kategori' => ['guru', 'ruangan']])->assertSessionHasErrorsIn('kosongkan', 'kategori');
        $this->assertDatabaseHas('pengguna', ['id' => $teacher->id]);
        $this->post($url, $confirmation + ['kategori' => ['guru', 'siswa', 'ruangan']])
            ->assertRedirect($page)->assertSessionHas('status_kosongkan');
        $this->assertDatabaseMissing('pengguna', ['id' => $teacher->id]);
        $this->assertDatabaseMissing('pengguna', ['id' => $student->id]);
        $this->assertDatabaseMissing('ruangan', ['id' => $this->ruangan->id]);
        $this->assertDatabaseHas('pengguna', ['id' => $this->admin->id]);
    }

    public function test_new_student_photo_is_removed_when_database_transaction_fails(): void
    {
        LogAktivitas::creating(function () {
            throw new RuntimeException('Simulated activity-log failure.');
        });

        try {
            $this->withoutExceptionHandling()->post(route('portal.master-data.pengguna.store', ['peran' => 'siswa']), [
                'no_peserta' => 'YP-SISWA-FAIL',
                'nama' => 'Siswa Gagal',
                'kelas_id' => $this->kelas->id,
                'sesi_id' => $this->sesi->id,
                'ruangan_id' => $this->ruangan->id,
                'username' => 'siswa-gagal',
                'password' => 'kata-sandi-siswa',
                'status_aktif' => 'Aktif',
                'foto' => UploadedFile::fake()->image('foto-gagal.jpg'),
            ]);

            $this->fail('The simulated activity-log failure should be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated activity-log failure.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('pengguna', ['username' => 'siswa-gagal']);
        $this->assertSame([], Storage::disk('public')->allFiles('foto-siswa'));
    }

    public function test_admin_cannot_delete_the_signed_in_account(): void
    {
        $this->from(route('portal.master-data.pengguna.index', ['peran' => 'guru']))
            ->delete(route('portal.master-data.pengguna.destroy', ['peran' => 'guru', 'user' => $this->admin->id]))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('pengguna', ['id' => $this->admin->id]);
    }

    public function test_admin_can_end_only_an_active_teacher_login_from_teacher_data(): void
    {
        $teacher = Pengguna::create(['peran' => 'guru', 'nama' => 'Guru Aktif', 'username' => 'guru-sesi-aktif', 'password' => 'kata-sandi-guru']);
        $expired = Pengguna::create(['peran' => 'guru', 'nama' => 'Guru Kedaluwarsa', 'username' => 'guru-sesi-lama', 'password' => 'kata-sandi-guru']);
        $teacher->forceFill(['active_login_token' => 'b58214a3-bfd1-472b-8443-2dcccbed01fd', 'active_login_expires_at' => now()->addHour()])->save();
        $expired->forceFill(['active_login_token' => 'ec945f0c-77f6-42e0-9152-0927b185f8e6', 'active_login_expires_at' => now()->subMinute()])->save();

        $route = fn (Pengguna $user) => route('portal.master-data.pengguna.end-login', ['peran' => 'guru', 'user' => $user->id]);
        $index = route('portal.master-data.pengguna.index', ['peran' => 'guru']);
        $this->actingAs($teacher)->post($route($teacher))->assertForbidden();
        $this->actingAs($this->admin)->get($index)->assertOk()
            ->assertSee($route($teacher))->assertDontSee($route($expired))->assertDontSee($route($this->admin));
        $this->post($route($this->admin))->assertNotFound();

        $this->from($index)->post($route($teacher))->assertRedirect($index)->assertSessionHas('status');
        $this->assertNull($teacher->fresh()->active_login_token);
        $this->assertNotNull($expired->fresh()->active_login_token);
        $this->assertTrue(Hash::check('kata-sandi-guru', $teacher->fresh()->password));
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'Mengakhiri sesi login guru Guru Aktif']);
        $this->get($index)->assertOk()->assertDontSee($route($teacher));
    }

    public function test_non_admin_cannot_manage_students_or_teachers(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Biasa',
            'username' => 'guru-biasa',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-GURU-1',
            'level_akses' => 'Guru',
        ]);
        $this->actingAs($guru);

        $this->get(route('portal.master-data.pengguna.index', ['peran' => 'siswa']))->assertForbidden();
    }
}
