<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\IdentitasSekolah;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Pengumuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_ten_latest_logs_and_can_clear_all_logs(): void
    {
        foreach (range(1, 12) as $number) {
            LogAktivitas::query()->create(['aktor' => 'Tes', 'aksi' => sprintf('Aktivitas #%02d!', $number), 'tipe' => 'info']);
        }
        $url = route('portal.logs.clear');
        $this->actingAs($this->createPengguna('guru', 'guru-log'))
            ->delete($url, ['konfirmasi' => 1])->assertForbidden();
        $this->actingAs($this->createPengguna('admin', 'admin-log'))
            ->get(route('portal.home'))->assertOk()
            ->assertSee('Aktivitas #12!')->assertSee('Aktivitas #03!')->assertDontSee('Aktivitas #02!')
            ->assertSee('fa-trash', false);
        $this->delete($url)->assertSessionHasErrors('konfirmasi');
        $this->assertDatabaseCount('log_aktivitas', 12);
        $this->delete($url, ['konfirmasi' => 1])->assertRedirect(route('portal.home'));
        $this->assertDatabaseCount('log_aktivitas', 0);
    }

    public function test_admin_dashboard_uses_sidebar_and_prototype_summary_sections(): void
    {
        $admin = $this->createPengguna('admin', 'admin-dashboard');
        $this->actingAs($admin);
        IdentitasSekolah::query()->create(['nama_sekolah' => 'SMK Dinamis Nusantara']);
        Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa Dashboard',
            'username' => 'siswa-dashboard',
            'password' => 'kata-sandi-rahasia',
            'no_peserta' => 'YP-DASH-001',
        ]);
        MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-DASH',
            'nama_mapel' => 'Matematika',
        ]);
        LogAktivitas::query()->create([
            'aktor' => 'Admin Uji',
            'aksi' => 'Membuka dashboard',
            'tipe' => 'info',
        ]);

        $response = $this->get(route('portal.home'))->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Master Data')
            ->assertSee('Pengumuman Ujian')
            ->assertSee('Log Aktivitas')
            ->assertSee('Data Siswa')
            ->assertSee('SMK Dinamis Nusantara')
            ->assertSee('fa-users', false)
            ->assertSee('fa-database', false)
            ->assertSee('fa-triangle-exclamation', false)
            ->assertSee('fa-book', false)
            ->assertSee('1', false)
            ->assertSee('MATA PELAJARAN')
            ->assertSee('Membuka dashboard');

        $content = $response->getContent();
        preg_match('/<aside id="portal-sidebar".*?<\/aside>/s', $content, $sidebar);
        preg_match('/<header.*?<\/header>/s', $content, $header);
        preg_match('/<summary[^>]*>.*?<\/summary>/s', $header[0] ?? '', $profileTrigger);
        $this->assertNotEmpty($sidebar);
        $this->assertNotEmpty($header);
        $this->assertNotEmpty($profileTrigger);
        $this->assertStringNotContainsString($admin->nama, $sidebar[0]);
        $this->assertStringContainsString('Admin / Proktor', $header[0]);
        $this->assertStringContainsString($admin->nama, $header[0]);
        $this->assertStringContainsString($admin->username, $header[0]);
        $this->assertStringNotContainsString('Admin / Proktor', $profileTrigger[0]);
        $this->assertStringNotContainsString($admin->username, $profileTrigger[0]);
        $this->assertStringContainsString('aria-label="Ikon profil default"', $profileTrigger[0]);
        $this->assertStringContainsString('>YP</div>', $sidebar[0]);
        $this->assertSame(0, preg_match('/<details\b[^>]*\bopen(?:\s|>)/', $response->getContent()));
    }

    public function test_school_logo_is_used_for_sidebar_and_favicon(): void
    {
        $logoPath = 'identitas-sekolah/logo/logo-sekolah.png';
        IdentitasSekolah::query()->create([
            'nama_sekolah' => 'SMK Logo Dinamis',
            'logo_path' => $logoPath,
        ]);

        $favicon = '<link rel="icon" href="'.asset('storage/'.$logoPath).'">';
        $this->get(route('login'))->assertOk()->assertSee($favicon, false);

        $this->actingAs($this->createPengguna('admin', 'admin-school-logo'));
        $response = $this->get(route('portal.home'))
            ->assertOk()
            ->assertSee($favicon, false)
            ->assertSee('alt="Logo SMK Logo Dinamis"', false)
            ->assertSee('src="'.asset('storage/'.$logoPath).'"', false);

        preg_match('/<aside id="portal-sidebar".*?<\/aside>/s', $response->getContent(), $sidebar);
        $this->assertNotEmpty($sidebar);
        $this->assertStringNotContainsString('>YP</div>', $sidebar[0]);
    }

    public function test_profile_menu_links_to_a_read_only_account_page_and_logout(): void
    {
        $admin = $this->createPengguna('admin', 'admin-profile');
        $this->actingAs($admin);

        $this->get(route('portal.home'))
            ->assertOk()
            ->assertSee(route('portal.profile'))
            ->assertSee('Keluar')
            ->assertSee('aria-label="Ikon profil default"', false);

        $this->get(route('portal.profile'))
            ->assertOk()
            ->assertSee('Profil Akun')
            ->assertSee($admin->nama)
            ->assertSee($admin->username)
            ->assertSee('Admin / Proktor');
    }

    public function test_protected_pages_are_not_cached_and_require_login_again_after_logout(): void
    {
        $admin = $this->createPengguna('admin', 'admin-logout');
        $this->actingAs($admin);

        $response = $this->get(route('portal.profile'))->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('portal.profile'))->assertRedirect(route('login'));
    }

    public function test_non_admin_lands_on_role_specific_page_and_cannot_open_another_roles_feature(): void
    {
        $guru = $this->createPengguna('guru', 'guru-dashboard');
        $admin = $this->createPengguna('admin', 'admin-teacher-home');
        $otherTeacher = $this->createPengguna('guru', 'other-teacher-home');
        $subject = MataPelajaran::create(['kode_mapel' => 'TEST-GURU', 'nama_mapel' => 'Mapel Guru']);
        foreach ([$guru, $otherTeacher] as $owner) {
            $bank = BankSoal::create([
                'kode_bank' => 'BANK-HOME-'.$owner->id,
                'mapel_id' => $subject->id,
                'guru_id' => $owner->id,
                'status_aktif' => true,
                'komposisi_json' => ['PG' => ['shown' => 1]],
            ]);
            $bank->butirSoal()->create([
                'tipe_soal' => 'PG',
                'pertanyaan_html' => 'Soal PG',
                'bobot_poin' => 1,
            ]);
        }
        BankSoal::create([
            'kode_bank' => 'BANK-HOME-EMPTY',
            'mapel_id' => $subject->id,
            'guru_id' => $guru->id,
            'status_aktif' => true,
        ]);
        Pengumuman::create(['judul' => 'Info Admin', 'isi' => 'Jadwal ujian baru', 'penulis_id' => $admin->id]);
        $this->actingAs($guru);

        $this->get(route('portal.home'))
            ->assertOk()
            ->assertViewHas('jumlahBankSoal', 2)
            ->assertViewHas('jumlahBankSoalValid', 1)
            ->assertViewHas('jumlahPerluKoreksi', 0)
            ->assertViewHas('jumlahNilai', 0)
            ->assertSee('Info Admin')
            ->assertSee('Beranda Guru')
            ->assertSee('Bank Soal Valid')
            ->assertSee('Koreksi Jawaban')
            ->assertSee('Lihat Nilai');

        $this->get(route('portal.question-banks.index'))
            ->assertOk()
            ->assertSee('Daftar Bank Soal')
            ->assertSee('Tambah Bank Soal')
            ->assertSee('Kelola bank soal milik Anda.');

        $this->get(route('portal.feature', ['feature' => 'essay-grading']))
            ->assertRedirect(route('portal.teacher-grading.essays.index'));

        $this->get(route('portal.feature', ['feature' => 'teacher-grades']))
            ->assertRedirect(route('portal.teacher-grading.grades.index'));

        $this->get(route('portal.feature', ['feature' => 'exam-room']))->assertNotFound();

        $this->actingAs($this->createPengguna('siswa', 'siswa-dashboard-role'));
        $this->get(route('portal.home'))
            ->assertRedirect(route('portal.student-exams.index'));

        $this->get(route('portal.student-exams.index'))
            ->assertOk()
            ->assertSee('Ruang Ujian')
            ->assertSee('Hasil Ujian');

        $this->get(route('portal.student-results.index'))
            ->assertOk()
            ->assertSee('Hasil Ujian');
    }

    public function test_navigation_expands_the_group_containing_the_current_page(): void
    {
        $this->actingAs($this->createPengguna('admin', 'admin-nav-active'));

        $response = $this->get(route('portal.master-data.index', ['dataset' => 'mata-pelajaran']))->assertOk();

        $this->assertSame(1, preg_match('/<details\b[^>]*\bopen(?:\s|>)/', $response->getContent()));
        $response->assertSee('Data Pelajaran');
    }

    public function test_admin_can_publish_and_delete_announcements_and_activity_is_logged(): void
    {
        $admin = $this->createPengguna('admin', 'admin-announcement');
        $this->actingAs($admin);

        $this->post(route('portal.announcements.store'), [
            'judul' => 'Jadwal Ujian',
            'isi' => 'Ujian dimulai minggu depan.',
            'prioritas' => 'Penting',
        ])->assertRedirect(route('portal.announcements.index'))
            ->assertSessionHas('status');

        $this->get(route('portal.home'))
            ->assertOk()
            ->assertSee('Jadwal Ujian')
            ->assertSee('Ujian dimulai minggu depan.');

        $pengumuman = $admin->fresh()->pengumumanDitulis()->firstOrFail();
        $this->get(route('portal.announcements.edit', $pengumuman))
            ->assertOk()
            ->assertSee('Jadwal Ujian');

        $this->put(route('portal.announcements.update', $pengumuman), [
            'judul' => 'Perubahan Jadwal Ujian',
            'isi' => 'Ujian dimulai hari Senin.',
            'prioritas' => 'Info',
        ])->assertRedirect(route('portal.announcements.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('pengumuman', [
            'id' => $pengumuman->id,
            'judul' => 'Perubahan Jadwal Ujian',
            'isi' => 'Ujian dimulai hari Senin.',
            'prioritas' => 'Info',
        ]);

        $this->delete(route('portal.announcements.destroy', $pengumuman))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('pengumuman', ['id' => $pengumuman->id]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $admin->nama,
            'aksi' => 'Membuat pengumuman: Jadwal Ujian',
            'tipe' => 'success',
        ]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $admin->nama,
            'aksi' => 'Memperbarui pengumuman: Perubahan Jadwal Ujian',
            'tipe' => 'info',
        ]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $admin->nama,
            'aksi' => 'Menghapus pengumuman: Perubahan Jadwal Ujian',
            'tipe' => 'warning',
        ]);
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' Uji',
            'username' => $username,
            'password' => 'kata-sandi-rahasia',
            'level_akses' => $peran === 'admin' ? 'Admin' : ($peran === 'guru' ? 'Guru' : null),
        ]);
    }
}
