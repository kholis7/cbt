<?php

namespace Tests\Feature;

use App\Models\IdentitasSekolah;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PengaturanAdminTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        $this->admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Pengaturan',
            'username' => 'admin-pengaturan',
            'password' => 'kata-sandi-rahasia',
            'level_akses' => 'Admin',
        ]);
        $this->actingAs($this->admin);
    }

    public function test_admin_can_update_singleton_system_settings(): void
    {
        $this->get(route('portal.settings.system.edit'))
            ->assertOk()
            ->assertSee('Gemini 2.5 Pro')
            ->assertSee('Maksimal Gagal Login');

        $this->put(route('portal.settings.system.update'), [
            'batas_fokus_detik' => 12,
            'minimal_selesai_menit' => 45,
            'durasi_token_menit' => 20,
            'maks_gagal_login' => 4,
            'provider_ai' => 'OpenAI GPT-4o',
        ])->assertRedirect(route('portal.settings.system.edit'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('pengaturan_sistem', 1);
        $this->assertDatabaseHas('pengaturan_sistem', [
            'id' => 1,
            'batas_fokus_detik' => 12,
            'minimal_selesai_menit' => 45,
            'durasi_token_menit' => 20,
            'maks_gagal_login' => 4,
            'provider_ai' => 'OpenAI GPT-4o',
        ]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $this->admin->nama,
            'aksi' => 'Memperbarui pengaturan sistem',
            'tipe' => 'info',
        ]);
    }

    public function test_system_settings_reject_out_of_range_values_and_unlisted_ai_providers(): void
    {
        $this->from(route('portal.settings.system.edit'))
            ->put(route('portal.settings.system.update'), [
                'batas_fokus_detik' => 0,
                'minimal_selesai_menit' => -1,
                'durasi_token_menit' => 20,
                'maks_gagal_login' => 4,
                'provider_ai' => 'Provider Tidak Terdaftar',
            ])
            ->assertSessionHasErrors(['batas_fokus_detik', 'minimal_selesai_menit', 'provider_ai']);

        $this->assertDatabaseCount('pengaturan_sistem', 0);
    }

    public function test_admin_can_save_school_identity_and_replace_its_images(): void
    {
        $this->get(route('portal.settings.school-identity.edit'))
            ->assertOk()
            ->assertSee('Identitas Sekolah');

        $this->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'SMKS YAPIIM INDRAMAYU',
            'npsn' => '20212345',
            'alamat' => 'Jalan Pendidikan',
            'kota' => 'Indramayu',
            'email' => 'info@yapiim.sch.id',
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
            'nama_kepsek' => 'Kepala Sekolah',
            'nip_kepsek' => 'NIP-KEPSEK',
            'nama_proktor' => 'Proktor CBT',
            'id_server' => 'SERVER-01',
            'logo' => UploadedFile::fake()->image('logo-lama.png'),
            'logo_tut_wuri' => UploadedFile::fake()->image('tut-wuri.png'),
            'ttd_kepsek' => UploadedFile::fake()->image('ttd-lama.png'),
        ])->assertRedirect(route('portal.settings.school-identity.edit'))
            ->assertSessionHas('status');

        $identitas = IdentitasSekolah::query()->findOrFail(1);
        $logoLama = $identitas->logo_path;
        $ttdLama = $identitas->ttd_kepsek_path;
        Storage::disk('public')->assertExists($logoLama);
        Storage::disk('public')->assertExists($identitas->logo_tut_wuri_path);
        Storage::disk('public')->assertExists($ttdLama);
        $this->assertSame('Ganjil', $identitas->semester);

        $this->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'SMKS YAPIIM INDRAMAYU',
            'semester' => 'Genap',
            'logo' => UploadedFile::fake()->image('logo-baru.png'),
        ])->assertRedirect(route('portal.settings.school-identity.edit'));

        $identitas->refresh();
        $this->assertSame('Genap', $identitas->semester);
        $this->assertNotSame($logoLama, $identitas->logo_path);
        $this->assertSame($ttdLama, $identitas->ttd_kepsek_path);
        Storage::disk('public')->assertMissing($logoLama);
        Storage::disk('public')->assertExists($identitas->logo_path);
        Storage::disk('public')->assertExists($ttdLama);
        $this->assertDatabaseCount('identitas_sekolah', 1);
    }

    public function test_school_identity_previews_use_the_active_request_host(): void
    {
        $identitas = IdentitasSekolah::query()->forceCreate([
            'id' => 1,
            'nama_sekolah' => 'SMKS YAPIIM INDRAMAYU',
            'logo_path' => 'identitas-sekolah/logo/logo.png',
            'ttd_kepsek_path' => 'identitas-sekolah/ttd-kepsek/ttd.png',
        ]);
        config(['filesystems.disks.public.url' => 'http://localhost/storage']);
        $requestUrl = 'http://192.168.1.25:8000'.route('portal.settings.school-identity.edit', [], false);

        $this->get($requestUrl)
            ->assertOk()
            ->assertSee('src="http://192.168.1.25:8000/storage/'.$identitas->logo_path.'"', false)
            ->assertSee('src="http://192.168.1.25:8000/storage/'.$identitas->ttd_kepsek_path.'"', false)
            ->assertDontSee('src="http://localhost/storage/', false);
    }

    public function test_school_identity_validation_preserves_existing_images(): void
    {
        $this->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'Sekolah',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]);

        $logo = IdentitasSekolah::query()->findOrFail(1)->logo_path;

        $this->from(route('portal.settings.school-identity.edit'))
            ->put(route('portal.settings.school-identity.update'), [
                'nama_sekolah' => 'Sekolah Baru',
                'email' => 'bukan-email',
            ])
            ->assertSessionHasErrors('email');

        Storage::disk('public')->assertExists($logo);
        $this->assertDatabaseHas('identitas_sekolah', [
            'id' => 1,
            'nama_sekolah' => 'Sekolah',
        ]);
    }

    public function test_new_identity_images_are_removed_when_saving_the_database_fails(): void
    {
        LogAktivitas::creating(function () {
            throw new RuntimeException('Simulated activity-log failure.');
        });

        try {
            $this->withoutExceptionHandling()->put(route('portal.settings.school-identity.update'), [
                'nama_sekolah' => 'SMKS YAPIIM INDRAMAYU',
                'logo' => UploadedFile::fake()->image('logo.png'),
                'ttd_kepsek' => UploadedFile::fake()->image('ttd.png'),
            ]);

            $this->fail('The simulated activity-log failure should be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated activity-log failure.', $exception->getMessage());
        }

        $this->assertDatabaseCount('identitas_sekolah', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('identitas-sekolah'));
    }

    public function test_non_admin_cannot_manage_school_or_system_settings(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru',
            'username' => 'guru-pengaturan',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-PENGATURAN',
            'level_akses' => 'Guru',
        ]);
        $this->actingAs($guru);

        $this->get(route('portal.settings.system.edit'))->assertForbidden();
        $this->put(route('portal.settings.system.update'))->assertForbidden();
        $this->get(route('portal.settings.school-identity.edit'))->assertForbidden();
        $this->put(route('portal.settings.school-identity.update'))->assertForbidden();
    }
}
