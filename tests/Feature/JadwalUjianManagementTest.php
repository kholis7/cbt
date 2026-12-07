<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\JadwalUjian;
use App\Models\JenisUjian;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\PengaturanSistem;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\TokenUjian;
use App\Models\UjianPeserta;
use App\Services\TokenUjianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class JadwalUjianManagementTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Pengguna $guru;

    private Kelas $kelas;

    private SesiUjian $sesi;

    private JenisUjian $jenis;

    private BankSoal $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = $this->createPengguna('admin', 'admin-jadwal');
        $this->guru = $this->createPengguna('guru', 'guru-jadwal');
        $level = Level::query()->create(['kode' => 'XI-JW', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-JW', 'nama' => 'Teknik Komputer']);
        $this->kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-JW',
            'nama' => 'XI TKJ',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $this->sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-JW',
            'nama_sesi' => 'Sesi Pagi',
            'status_aktif' => true,
        ]);
        $this->jenis = JenisUjian::query()->create([
            'kode' => 'PTS-JW',
            'nama' => 'PTS',
            'status_aktif' => true,
        ]);
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-JW',
            'nama_mapel' => 'Matematika',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-JW',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guru->id,
            'status_aktif' => true,
        ]);
        $this->bank->kelas()->attach($this->kelas);
        ButirSoal::query()->create([
            'bank_soal_id' => $this->bank->id,
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Berapa 1 + 1?</p>',
            'opsi_json' => ['A' => '1', 'B' => '2'],
            'kunci_jawaban_json' => ['B'],
            'bobot_poin' => 1,
        ]);
    }

    public function test_create_form_defaults_to_active_exam_type_and_session_one(): void
    {
        $sessionOne = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-01',
            'nama_sesi' => 'Sesi 1',
            'status_aktif' => true,
        ]);

        $this->actingAs($this->admin)->get(route('portal.schedules.create'))
            ->assertOk()
            ->assertViewHas('schedule', fn (JadwalUjian $schedule) => $schedule->jenis_ujian_id === $this->jenis->id
                && $schedule->sesi_id === $sessionOne->id);
    }

    public function test_admin_can_create_schedule_and_only_matching_active_students_are_assigned(): void
    {
        $siswaSesuai = $this->createStudent('siswa-jadwal-sesuai', $this->kelas, $this->sesi);
        $kelasLain = Kelas::query()->create([
            'kode' => 'XI-TKJ-LAIN',
            'nama' => 'XI TKJ 2',
            'level_id' => $this->kelas->level_id,
            'kejuruan_id' => $this->kelas->kejuruan_id,
        ]);
        $this->createStudent('siswa-jadwal-kelas-lain', $kelasLain, $this->sesi);
        $sesiLain = SesiUjian::query()->create(['kode_sesi' => 'SESI-LAIN', 'nama_sesi' => 'Sesi Siang']);
        $this->createStudent('siswa-jadwal-sesi-lain', $this->kelas, $sesiLain);
        $siswaNonaktif = $this->createStudent('siswa-jadwal-nonaktif', $this->kelas, $this->sesi, 'Tidak Aktif');
        $this->actingAs($this->admin);

        $this->get(route('portal.schedules.create'))
            ->assertOk()
            ->assertSee('Buat Jadwal Ujian')
            ->assertSee('BANK-JW');

        $this->post(route('portal.schedules.store'), $this->schedulePayload(['waktu_selesai' => '2026-12-01T08:30']))
            ->assertRedirect(route('portal.schedules.index'))
            ->assertSessionHas('status');

        $schedule = JadwalUjian::query()->firstOrFail();
        $this->get(route('portal.schedules.edit', $schedule))
            ->assertOk()
            ->assertSee('Edit Jadwal Ujian');
        $this->assertSame(90, $schedule->lama_menit);
        $this->assertSame('2026-12-01 09:30:00', $schedule->waktu_selesai->toDateTimeString());
        $this->assertSame(1, $schedule->peserta()->count());
        $this->assertDatabaseHas('ujian_peserta', [
            'jadwal_id' => $schedule->id,
            'siswa_id' => $siswaSesuai->id,
        ]);
        $this->assertDatabaseMissing('ujian_peserta', ['jadwal_id' => $schedule->id, 'siswa_id' => $siswaNonaktif->id]);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'Membuat jadwal ujian BANK-JW', 'tipe' => 'success']);
    }

    public function test_new_schedule_uses_system_minimum_and_allows_a_schedule_override(): void
    {
        $this->createStudent('siswa-minimal-jadwal', $this->kelas, $this->sesi);
        $this->actingAs($this->admin)->put(route('portal.settings.system.update'), [
            'batas_fokus_detik' => 10,
            'minimal_selesai_menit' => 45,
            'durasi_token_menit' => 15,
            'maks_gagal_login' => 5,
            'provider_ai' => 'Gemini 2.5 Pro',
        ])->assertRedirect(route('portal.settings.system.edit'))->assertSessionHasNoErrors();

        $this->get(route('portal.schedules.create'))->assertOk()
            ->assertViewHas('schedule', fn (JadwalUjian $schedule) => $schedule->minimal_selesai_menit === 45);

        $this->post(route('portal.schedules.store'), $this->schedulePayload([
            'minimal_selesai_menit' => 25,
        ]))->assertRedirect(route('portal.schedules.index'))->assertSessionHasNoErrors();
        $schedule = JadwalUjian::query()->firstOrFail();
        $this->get(route('portal.schedules.edit', $schedule))->assertOk()
            ->assertViewHas('schedule', fn (JadwalUjian $schedule) => $schedule->minimal_selesai_menit === 25);
        $this->assertDatabaseHas('pengaturan_sistem', ['id' => 1, 'minimal_selesai_menit' => 45]);
    }

    public function test_create_form_lists_already_scheduled_banks_last(): void
    {
        JadwalUjian::query()->create($this->schedulePayload(['waktu_selesai' => '2026-12-01T09:30']));
        $newBank = $this->bank->replicate();
        $newBank->kode_bank = 'Z-BANK-BELUM';
        $newBank->save();

        $this->actingAs($this->admin)->get(route('portal.schedules.create'))
            ->assertOk()
            ->assertSeeInOrder(['Z-BANK-BELUM', 'BANK-JW', 'Sudah dijadwalkan'])
            ->assertSeeInOrder(['Waktu Mulai', 'Durasi (menit)', 'Waktu Selesai']);
    }

    public function test_schedule_rejects_invalid_duration_but_allows_empty_bank(): void
    {
        $student = $this->createStudent('siswa-jadwal-invalid', $this->kelas, $this->sesi);
        $this->actingAs($this->admin);

        $this->from(route('portal.schedules.create'))
            ->post(route('portal.schedules.store'), $this->schedulePayload([
                'lama_menit' => 30,
                'minimal_selesai_menit' => 91,
            ]))
            ->assertRedirect(route('portal.schedules.create'))
            ->assertSessionHasErrors('minimal_selesai_menit');

        $this->bank->butirSoal()->delete();
        $this->get(route('portal.schedules.create'))->assertOk()->assertSee('0 soal');
        $this->from(route('portal.schedules.create'))
            ->post(route('portal.schedules.store'), $this->schedulePayload())
            ->assertRedirect(route('portal.schedules.index'))
            ->assertSessionHasNoErrors();
        $schedule = JadwalUjian::query()->firstOrFail();
        $this->assertSame($this->bank->id, $schedule->bank_soal_id);
        $this->assertDatabaseHas('ujian_peserta', ['jadwal_id' => $schedule->id, 'siswa_id' => $student->id]);
    }

    public function test_edit_keeps_started_participant_history_when_schedule_target_would_change(): void
    {
        $siswa = $this->createStudent('siswa-jadwal-sudah-mulai', $this->kelas, $this->sesi);
        $schedule = JadwalUjian::query()->create($this->schedulePayload(['waktu_selesai' => '2026-12-01T09:30']));
        $participant = UjianPeserta::query()->create([
            'jadwal_id' => $schedule->id,
            'siswa_id' => $siswa->id,
            'mulai_pada' => now(),
        ]);
        $newClass = Kelas::query()->create([
            'kode' => 'XI-TKJ-BARU',
            'nama' => 'XI TKJ Baru',
            'level_id' => $this->kelas->level_id,
            'kejuruan_id' => $this->kelas->kejuruan_id,
        ]);
        $this->createStudent('siswa-jadwal-target-baru', $newClass, $this->sesi);
        $newBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-JW-BARU',
            'mapel_id' => $this->bank->mapel_id,
            'guru_id' => $this->guru->id,
            'status_aktif' => true,
        ]);
        $newBank->kelas()->attach($newClass);
        ButirSoal::query()->create([
            'bank_soal_id' => $newBank->id,
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Soal baru</p>',
            'opsi_json' => ['A' => 'A', 'B' => 'B'],
            'kunci_jawaban_json' => ['A'],
        ]);
        $this->actingAs($this->admin);

        $this->from(route('portal.schedules.edit', $schedule))
            ->put(route('portal.schedules.update', $schedule), $this->schedulePayload([
                'bank_soal_id' => $newBank->id,
            ]))
            ->assertRedirect(route('portal.schedules.edit', $schedule))
            ->assertSessionHasErrors('bank_soal_id');

        $this->assertDatabaseHas('ujian_peserta', ['id' => $participant->id, 'siswa_id' => $siswa->id]);
        $this->assertSame($this->bank->id, $schedule->fresh()->bank_soal_id);
    }

    public function test_participant_status_filters_running_and_finishes_expired_attempts(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');
        $absent = $this->createStudent('a-belum-mulai', $this->kelas, $this->sesi);
        $running = $this->createStudent('z-sedang-ujian', $this->kelas, $this->sesi);
        $schedule = JadwalUjian::query()->create($this->schedulePayload(['waktu_selesai' => '2026-12-01T09:30']));
        $schedule->peserta()->create(['siswa_id' => $absent->id]);
        $question = $this->bank->butirSoal()->firstOrFail();
        $attempt = $schedule->peserta()->create([
            'siswa_id' => $running->id,
            'mulai_pada' => now()->subMinutes(23),
            'soal_terpilih_json' => [$question->id],
        ]);
        $attempt->jawaban()->create(['butir_soal_id' => $question->id, 'jawaban_json' => 0, 'is_benar' => true]);

        $url = route('portal.schedules.participants', $schedule);
        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertDontSee($absent->nama)->assertSee($running->nama)
            ->assertSee('23 menit')->assertSee('(1 jawaban)');

        $attempt->update(['status' => 'Terkunci']);
        Carbon::setTestNow('2026-12-01 09:30:00');
        $this->get(route('portal.monitoring.index'))->assertOk();
        $this->get($url)->assertOk()->assertSeeInOrder([$running->nama, $absent->nama])->assertSee('Belum Ujian');
        $this->assertSame('Selesai', $attempt->fresh()->status);
    }

    public function test_admin_can_finish_all_started_participants_without_marking_absent_students_finished(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');
        $schedule = JadwalUjian::query()->create($this->schedulePayload(['waktu_selesai' => '2026-12-01T09:30']));
        $absent = $schedule->peserta()->create(['siswa_id' => $this->createStudent('absen-finish', $this->kelas, $this->sesi)->id]);
        $attempt = $schedule->peserta()->create([
            'siswa_id' => $this->createStudent('aktif-finish', $this->kelas, $this->sesi)->id,
            'mulai_pada' => now()->subMinutes(10),
            'soal_terpilih_json' => [$this->bank->butirSoal()->firstOrFail()->id],
        ]);

        $url = route('portal.schedules.participants.finish', $schedule);
        $this->actingAs($this->guru)->post($url, ['konfirmasi' => 1])->assertForbidden();
        $this->actingAs($this->admin)->post($url)->assertSessionHasErrors('konfirmasi');
        $this->post($url, ['konfirmasi' => 1])->assertRedirect(route('portal.schedules.participants', $schedule));
        $this->assertSame('Selesai', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->nilai_akhir);
        $this->assertNull($absent->fresh()->selesai_pada);
    }

    public function test_schedule_with_started_participants_cannot_be_deleted(): void
    {
        $siswa = $this->createStudent('siswa-jadwal-riwayat', $this->kelas, $this->sesi);
        $schedule = JadwalUjian::query()->create($this->schedulePayload(['waktu_selesai' => '2026-12-01T09:30']));
        UjianPeserta::query()->create([
            'jadwal_id' => $schedule->id,
            'siswa_id' => $siswa->id,
            'mulai_pada' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('portal.schedules.destroy', $schedule))
            ->assertSessionHasErrors('jadwal');

        $this->assertDatabaseHas('jadwal_ujian', ['id' => $schedule->id]);
    }

    public function test_token_is_created_lazily_and_uses_configured_lifetime(): void
    {
        Carbon::setTestNow('2026-11-27 08:00:00');
        PengaturanSistem::query()->create(['durasi_token_menit' => 20]);

        $this->actingAs($this->admin)
            ->get(route('portal.schedules.index'))
            ->assertOk()
            ->assertSee('Global Token Ujian');

        $token = TokenUjian::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^YPM[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}$/', $token->kode_token);
        $this->assertSame('2026-11-27 08:20:00', $token->berlaku_sampai->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'Memperbarui Global Token secara otomatis']);

        Carbon::setTestNow();
    }

    public function test_expired_token_is_renewed_once_and_manual_refresh_is_logged(): void
    {
        Carbon::setTestNow('2026-11-27 08:00:00');
        PengaturanSistem::query()->create(['durasi_token_menit' => 15]);
        $tokenService = app(TokenUjianService::class);
        $original = $tokenService->activeToken();
        Carbon::setTestNow('2026-11-27 08:16:00');

        $this->actingAs($this->admin)
            ->post(route('portal.schedules.token.refresh'))
            ->assertRedirect(route('portal.schedules.index'));

        $current = TokenUjian::query()->firstOrFail();
        $this->assertNotSame($original->kode_token, $current->kode_token);
        $this->assertSame(1, TokenUjian::query()->count());
        $this->assertSame('2026-11-27 08:31:00', $current->berlaku_sampai->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('log_aktivitas', [
            'aktor' => $this->admin->nama,
            'aksi' => 'Memperbarui Global Token secara manual',
            'tipe' => 'warning',
        ]);

        Carbon::setTestNow();
    }

    public function test_schedule_list_orders_running_and_upcoming_exams_before_ended_exams(): void
    {
        Carbon::setTestNow('2026-12-07 10:00:00');
        $createSchedule = fn (string $start, string $end) => JadwalUjian::query()->create(
            $this->schedulePayload(['waktu_mulai' => $start, 'waktu_selesai' => $end])
        );

        $later = $createSchedule('2026-12-14 08:00:00', '2026-12-14 09:00:00');
        $ended = $createSchedule('2026-12-07 09:00:00', '2026-12-07 10:00:00');
        $next = $createSchedule('2026-12-07 10:30:00', '2026-12-07 11:30:00');
        $running = $createSchedule('2026-12-07 09:30:00', '2026-12-07 10:30:00');

        $response = $this->actingAs($this->admin)->get(route('portal.schedules.index'))->assertOk();
        $this->assertSame(
            [$running->id, $next->id, $later->id, $ended->id],
            $response->viewData('jadwal')->getCollection()->modelKeys(),
        );
    }

    public function test_only_admin_can_access_schedule_management(): void
    {
        $this->actingAs($this->guru)
            ->get(route('portal.schedules.index'))
            ->assertForbidden();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('portal.schedules.index'))
            ->assertRedirect(route('login'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function schedulePayload(array $overrides = []): array
    {
        return array_replace([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $this->jenis->id,
            'sesi_id' => $this->sesi->id,
            'pengawas_id' => $this->guru->id,
            'waktu_mulai' => '2026-12-01T08:00',
            'lama_menit' => 90,
            'minimal_selesai_menit' => 30,
            'kkm' => 75,
            'status_aktif' => '1',
            'acak_soal' => '1',
            'acak_opsi' => '1',
            'pakai_token' => '1',
            'tampil_hasil' => '1',
            'izinkan_reset_login' => '1',
        ], $overrides);
    }

    private function createStudent(string $username, Kelas $kelas, SesiUjian $sesi, string $status = 'Aktif'): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa '.str_replace('-', ' ', $username),
            'username' => $username,
            'password' => 'password',
            'status_aktif' => $status,
            'no_peserta' => strtoupper($username),
            'kelas_id' => $kelas->id,
            'level_id' => $kelas->level_id,
            'kejuruan_id' => $kelas->kejuruan_id,
            'sesi_id' => $sesi->id,
        ]);
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' '.str_replace('-', ' ', $username),
            'username' => $username,
            'password' => 'password',
            'status_aktif' => 'Aktif',
            'level_akses' => ucfirst($peran),
        ]);
    }
}
