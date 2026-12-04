<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\JadwalUjian;
use App\Models\JawabanPeserta;
use App\Models\JenisUjian;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringPesertaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Pengguna $guru;

    private Pengguna $siswa;

    private BankSoal $bankSoal;

    private JadwalUjian $jadwal;

    private ButirSoal $butirSoal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = $this->createPengguna('admin', 'admin-monitoring');
        $this->guru = $this->createPengguna('guru', 'guru-monitoring');
        $level = Level::query()->create(['kode' => 'XI-MON', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-MON', 'nama' => 'Teknik Komputer']);
        $kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-MON',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-MON',
            'nama_sesi' => 'Sesi Pagi',
            'status_aktif' => true,
        ]);
        $this->siswa = Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa Monitoring',
            'username' => 'siswa-monitoring',
            'password' => 'password',
            'no_peserta' => 'NIS-MON-001',
            'kelas_id' => $kelas->id,
            'sesi_id' => $sesi->id,
        ]);
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-MON',
            'nama_mapel' => 'Matematika',
        ]);
        $this->bankSoal = BankSoal::query()->create([
            'kode_bank' => 'BANK-MON',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guru->id,
            'status_aktif' => true,
        ]);
        $this->bankSoal->kelas()->attach($kelas);
        $this->butirSoal = ButirSoal::query()->create([
            'bank_soal_id' => $this->bankSoal->id,
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Berapa 2 + 2?</p>',
            'opsi_json' => ['A' => '3', 'B' => '4'],
            'kunci_jawaban_json' => ['B'],
        ]);
        $jenis = JenisUjian::query()->create([
            'kode' => 'PTS-MON',
            'nama' => 'PTS',
            'status_aktif' => true,
        ]);
        $this->jadwal = JadwalUjian::query()->create([
            'bank_soal_id' => $this->bankSoal->id,
            'jenis_ujian_id' => $jenis->id,
            'sesi_id' => $sesi->id,
            'waktu_mulai' => now()->subHour(),
            'waktu_selesai' => now()->addHour(),
            'minimal_selesai_menit' => 0,
            'kkm' => 75,
            'status_aktif' => true,
        ]);
    }

    public function test_monitoring_lists_started_sessions_with_progress_and_locked_action(): void
    {
        $active = $this->createParticipant([
            'mulai_pada' => now()->subMinutes(10),
            'status' => 'Terkunci',
            'jumlah_pelanggaran' => 2,
            'heartbeat_terakhir' => now()->subMinute(),
        ]);
        JawabanPeserta::query()->create([
            'ujian_peserta_id' => $active->id,
            'butir_soal_id' => $this->butirSoal->id,
            'jawaban_json' => ['pilihan' => 'B'],
            'is_benar' => true,
        ]);
        $belumMulai = $this->createPengguna('siswa', 'siswa-monitoring-belum-mulai');
        UjianPeserta::query()->create([
            'jadwal_id' => $this->jadwal->id,
            'siswa_id' => $belumMulai->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('portal.monitoring.index'))
            ->assertOk()
            ->assertSee('Monitoring Peserta')
            ->assertSee('NIS-MON-001')
            ->assertSee('Matematika')
            ->assertSee('1/1 soal')
            ->assertSee('Terkunci')
            ->assertSee('Buka Kunci')
            ->assertDontSee($belumMulai->nama);
    }

    public function test_completed_attempt_disappears_from_monitoring_when_schedule_ends(): void
    {
        $participant = $this->createParticipant([
            'mulai_pada' => now()->subMinutes(15),
            'selesai_pada' => now()->subMinute(),
            'status' => 'Selesai',
        ]);
        $this->siswa->forceFill([
            'active_login_token' => (string) \Illuminate\Support\Str::uuid(),
            'active_login_expires_at' => now()->addHours(2),
        ])->save();

        $url = route('portal.monitoring.index');
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee($this->siswa->nama);
        $this->travel(61)->minutes();
        $this->get($url)->assertOk()->assertDontSee($this->siswa->nama);
        $this->get(route('portal.monitoring.students.index'))->assertOk()->assertSee($this->siswa->nama);
        $this->assertModelExists($participant);
    }

    public function test_proctor_can_unlock_session_without_resetting_answers_or_progress(): void
    {
        $participant = $this->createParticipant([
            'mulai_pada' => now()->subMinutes(12),
            'status' => 'Terkunci',
            'jumlah_pelanggaran' => 3,
        ]);
        $this->createAnswer($participant);
        $startedAt = $participant->mulai_pada;

        $this->actingAs($this->admin)
            ->post(route('portal.monitoring.unlock', $participant))
            ->assertRedirect(route('portal.monitoring.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $participant->id,
            'status' => 'Mengerjakan',
            'jumlah_pelanggaran' => 3,
            'mulai_pada' => $startedAt->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('jawaban_peserta', ['ujian_peserta_id' => $participant->id]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $this->admin->nama,
            'aksi' => 'Membuka kunci sesi ujian '.$this->siswa->nama,
            'tipe' => 'success',
        ]);
    }

    public function test_bulk_end_login_respects_applied_class_filter_and_preserves_answers(): void
    {
        $outside = $this->createPengguna('siswa', 'siswa-luar-filter');
        foreach ([$this->siswa, $outside, $this->guru] as $user) {
            $user->forceFill([
                'active_login_token' => (string) \Illuminate\Support\Str::uuid(),
                'active_login_expires_at' => now()->addHour(),
            ])->save();
        }
        $answer = $this->createAnswer($this->createParticipant(['mulai_pada' => now()]));
        $filters = ['kelas_id' => $this->siswa->kelas_id];
        $url = route('portal.monitoring.students.end-all');
        $index = route('portal.monitoring.students.index', $filters);

        $this->actingAs($this->guru)->post($url, $filters + ['konfirmasi' => 1])->assertForbidden();
        $this->actingAs($this->admin)->get($index)->assertOk()
            ->assertSeeInOrder(['No.', 'Nama Siswa', 'No. Peserta', 'Kelas', 'Status Login', 'Aksi'])
            ->assertSee('Akhiri Semua Sesi (1)')->assertDontSee($outside->nama);
        $this->from($index)->post($url, $filters)->assertSessionHasErrors('konfirmasi');
        $this->post($url, $filters + ['konfirmasi' => 1])->assertRedirect($index)->assertSessionHas('status');
        $this->assertNull($this->siswa->fresh()->active_login_token);
        $this->assertTrue($outside->fresh()->hasActiveLogin());
        $this->assertTrue($this->guru->fresh()->hasActiveLogin());
        $this->assertModelExists($answer);
    }

    public function test_admin_can_end_only_marked_student_logins(): void
    {
        $second = $this->createPengguna('siswa', 'siswa-pilihan-kedua');
        $unselected = $this->createPengguna('siswa', 'siswa-tidak-dipilih');
        foreach ([$this->siswa, $second, $unselected, $this->guru] as $user) {
            $user->forceFill([
                'active_login_token' => (string) \Illuminate\Support\Str::uuid(),
                'active_login_expires_at' => now()->addHour(),
            ])->save();
        }

        $url = route('portal.monitoring.students.end-selected');
        $this->actingAs($this->admin)->get(route('portal.monitoring.students.index'))->assertOk()
            ->assertSee('Akhiri Sesi Terpilih')->assertSee('name="selected_students[]"', false);
        $this->post($url)->assertSessionHasErrors('selected_students');
        $this->post($url, ['selected_students' => [$this->siswa->id, $second->id, $this->guru->id]])
            ->assertRedirect(route('portal.monitoring.students.index'))->assertSessionHasNoErrors();

        $this->assertFalse($this->siswa->fresh()->hasActiveLogin());
        $this->assertFalse($second->fresh()->hasActiveLogin());
        $this->assertTrue($unselected->fresh()->hasActiveLogin());
        $this->assertTrue($this->guru->fresh()->hasActiveLogin());
    }

    public function test_student_login_pagination_shows_numbered_links_and_preserves_search(): void
    {
        foreach (range(1, 21) as $number) {
            $this->createPengguna('siswa', 'pagination-siswa-'.$number);
        }

        $this->actingAs($this->admin)->get(route('portal.monitoring.students.index', ['cari_login' => 'pagination-siswa']))
            ->assertOk()
            ->assertSee('aria-current="page" aria-label="Halaman 1"', false)
            ->assertSee('aria-label="Halaman 2"', false)
            ->assertSee('cari_login=pagination-siswa&amp;login_page=2', false)
            ->assertDontSee('pagination.previous')
            ->assertDontSee('pagination.next');
    }

    public function test_proctor_can_find_and_end_login_before_a_student_starts_an_exam(): void
    {
        $student = $this->createPengguna('siswa', 'siswa-login-tanpa-ujian');
        $student->forceFill([
            'active_login_token' => '2b4a5e2b-5265-497b-a77c-d49e1d3938d4',
            'active_login_expires_at' => now()->addHour(),
        ])->save();

        $index = route('portal.monitoring.students.index');
        $endLogin = route('portal.monitoring.students.end-login', $student->id);
        $this->actingAs($this->guru)->post($endLogin)->assertForbidden();
        $this->actingAs($this->admin)->get($index)->assertOk()
            ->assertViewHas('studentLogins', fn ($users) => $users->contains('id', $student->id))
            ->assertSee($endLogin)->assertSee('Login aktif');

        $this->post($endLogin)->assertRedirect($index);
        $this->assertNull($student->fresh()->active_login_token);
        $this->get(route('portal.monitoring.students.index', ['cari_login' => $student->username]))->assertOk()
            ->assertSee($student->nama)->assertSee('Tidak ada sesi aktif')->assertDontSee($endLogin);
    }

    public function test_proctor_can_end_login_and_student_can_continue_on_a_new_device(): void
    {
        $participant = $this->createParticipant(['mulai_pada' => now()->subMinutes(2)]);
        $answer = $this->createAnswer($participant);
        $credentials = ['username' => $this->siswa->username, 'password' => 'password'];

        $this->post(route('login.store'), $credentials)->assertRedirect(route('portal.home'));
        $oldToken = $this->siswa->fresh()->active_login_token;
        $this->assertNotNull($oldToken);
        $this->assertAuthenticatedAs($this->siswa);

        $guardKey = auth()->guard('web')->getName();
        session()->flush();
        auth()->forgetGuards();
        $this->from(route('login'))->post(route('login.store'), $credentials)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'Akun masih masuk di perangkat lain. Keluar dari perangkat tersebut atau hubungi proktor jika perangkat bermasalah.']);
        $this->assertGuest();

        $this->actingAs($this->admin)->post(route('portal.monitoring.end-login', $participant))
            ->assertRedirect(route('portal.monitoring.index'));
        $this->assertNull($this->siswa->fresh()->active_login_token);

        auth()->forgetGuards();
        $this->withSession([$guardKey => $this->siswa->id, 'active_login_token' => $oldToken])
            ->getJson(route('portal.profile'))->assertUnauthorized();

        auth()->forgetGuards();
        $this->post(route('login.store'), $credentials)->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->siswa);
        $this->assertNotSame($oldToken, $this->siswa->fresh()->active_login_token);
        $this->assertModelExists($answer);
        $this->assertSame('Mengerjakan', $participant->fresh()->status);
        $this->assertEquals($participant->mulai_pada, $participant->fresh()->mulai_pada);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertNull($this->siswa->fresh()->active_login_token);
    }

    public function test_reset_clears_answers_results_and_timestamps_but_keeps_participant_assignment(): void
    {
        $participant = $this->createParticipant([
            'mulai_pada' => now()->subHour(),
            'selesai_pada' => now()->subMinutes(5),
            'komposisi_nilai_json' => ['PG' => ['weight' => 100]],
            'status' => 'Selesai',
            'jumlah_pelanggaran' => 4,
            'jumlah_benar' => 1,
            'nilai_otomatis' => 80,
            'nilai_esai' => 75,
            'nilai_akhir' => 77.5,
            'heartbeat_terakhir' => now()->subMinutes(5),
        ]);
        $this->createAnswer($participant);

        $this->actingAs($this->admin)
            ->post(route('portal.monitoring.reset', $participant))
            ->assertRedirect(route('portal.monitoring.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $participant->id,
            'jadwal_id' => $this->jadwal->id,
            'siswa_id' => $this->siswa->id,
            'mulai_pada' => null,
            'selesai_pada' => null,
            'komposisi_nilai_json' => null,
            'status' => 'Mengerjakan',
            'jumlah_pelanggaran' => 0,
            'jumlah_benar' => 0,
            'jumlah_salah' => 0,
            'nilai_otomatis' => null,
            'nilai_esai' => null,
            'nilai_akhir' => null,
            'heartbeat_terakhir' => null,
        ]);
        $this->assertDatabaseMissing('jawaban_peserta', ['ujian_peserta_id' => $participant->id]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $this->admin->nama,
            'aksi' => 'Mereset sesi ujian '.$this->siswa->nama.' beserta jawaban tersimpan',
            'tipe' => 'warning',
        ]);
    }

    public function test_invalid_unlock_and_reset_are_rejected_without_changing_session(): void
    {
        $participant = $this->createParticipant();
        $this->actingAs($this->admin);

        $this->post(route('portal.monitoring.unlock', $participant))
            ->assertSessionHasErrors('sesi');
        $this->post(route('portal.monitoring.reset', $participant))
            ->assertSessionHasErrors('sesi');

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $participant->id,
            'status' => 'Mengerjakan',
            'mulai_pada' => null,
        ]);
    }

    public function test_monitoring_and_session_actions_are_limited_to_admins(): void
    {
        $participant = $this->createParticipant(['mulai_pada' => now(), 'status' => 'Terkunci']);

        $this->actingAs($this->guru)
            ->get(route('portal.monitoring.index'))
            ->assertForbidden();

        $this->post(route('portal.monitoring.unlock', $participant))
            ->assertForbidden();
        $this->post(route('portal.monitoring.end-login', $participant))
            ->assertForbidden();
    }

    private function createParticipant(array $overrides = []): UjianPeserta
    {
        return UjianPeserta::query()->create(array_replace([
            'jadwal_id' => $this->jadwal->id,
            'siswa_id' => $this->siswa->id,
        ], $overrides));
    }

    private function createAnswer(UjianPeserta $participant): JawabanPeserta
    {
        return JawabanPeserta::query()->create([
            'ujian_peserta_id' => $participant->id,
            'butir_soal_id' => $this->butirSoal->id,
            'jawaban_json' => ['pilihan' => 'B'],
            'is_benar' => true,
            'is_ragu' => false,
        ]);
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' '.str_replace('-', ' ', $username),
            'username' => $username,
            'password' => 'password',
            'level_akses' => $peran === 'admin' ? 'Admin' : ($peran === 'guru' ? 'Guru' : null),
        ]);
    }
}
