<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\JadwalUjian;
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

class StudentExamResultsTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $student;

    private Kelas $class;

    private Kelas $otherClass;

    private BankSoal $bank;

    private JenisUjian $examType;

    private SesiUjian $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $level = Level::query()->create(['kode' => 'XI-RES', 'nama' => 'Kelas XI']);
        $program = Kejuruan::query()->create(['kode' => 'TKJ-RES', 'nama' => 'Teknik Komputer']);
        $this->class = Kelas::query()->create([
            'kode' => 'XI-TKJ-RES',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $program->id,
        ]);
        $this->otherClass = Kelas::query()->create([
            'kode' => 'XI-TKJ-RES2',
            'nama' => 'XI TKJ 2',
            'level_id' => $level->id,
            'kejuruan_id' => $program->id,
        ]);
        $this->student = $this->createStudent('siswa-hasil-utama', $this->class);
        $subject = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-RES',
            'nama_mapel' => 'Matematika',
        ]);
        $teacher = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Hasil',
            'username' => 'guru-hasil',
            'password' => 'password',
            'level_akses' => 'Guru',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-RES',
            'mapel_id' => $subject->id,
            'guru_id' => $teacher->id,
        ]);
        $this->examType = JenisUjian::query()->create([
            'kode' => 'PTS-RES',
            'nama' => 'PTS',
        ]);
        $this->session = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-RES',
            'nama_sesi' => 'Sesi Pagi',
        ]);
    }

    public function test_results_show_only_the_signed_in_students_completed_attempts_and_respect_visibility(): void
    {
        $visibleSchedule = $this->createSchedule(true);
        $hiddenSchedule = $this->createSchedule(false);
        $pendingSchedule = $this->createSchedule(true);
        $this->createAttempt($this->student, $visibleSchedule, '80.50');
        $this->createAttempt($this->student, $hiddenSchedule, '99.00');
        $this->createAttempt($this->student, $pendingSchedule, null);
        $this->createAttempt($this->createStudent('siswa-hasil-lain', $this->class), $visibleSchedule, '100.00');
        $inProgress = $this->createAttempt($this->student, $this->createSchedule(true), '70.00');
        $inProgress->update(['status' => 'Mengerjakan']);

        $this->actingAs($this->student)
            ->get(route('portal.student-results.index'))
            ->assertOk()
            ->assertSee('Hasil Ujian')
            ->assertSee('80.50')
            ->assertSee('Nilai Tidak Ditampilkan')
            ->assertSee('Menunggu koreksi esai')
            ->assertDontSee('99.00')
            ->assertDontSee('100.00')
            ->assertDontSee('70.00');
    }

    public function test_ranking_lists_classmates_in_the_same_subject_across_visible_schedules(): void
    {
        $schedule = $this->createSchedule(true);
        $myAttempt = $this->createAttempt($this->student, $schedule, '80.00');
        $higherStudent = $this->createStudent('siswa-hasil-tinggi', $this->class);
        $this->createAttempt($higherStudent, $schedule, '90.00');
        $this->createAttempt($this->createStudent('siswa-hasil-kelas-lain', $this->otherClass), $schedule, '100.00');
        $this->createAttempt($this->createStudent('siswa-hasil-jadwal-lain', $this->class), $this->createSchedule(true), '99.00');
        $this->createAttempt($this->createStudent('siswa-hasil-belum-nilai', $this->class), $schedule, null);
        $this->createAttempt($this->createStudent('siswa-jadwal-tersembunyi', $this->class), $this->createSchedule(false), '98.00');
        $this->createAttempt($higherStudent, $this->createSchedule(true), '85.00');

        $this->actingAs($this->student)
            ->get(route('portal.student-results.ranking', $myAttempt))
            ->assertOk()
            ->assertSeeInOrder(['Siswa hasil jadwal lain', 'Siswa hasil tinggi', 'Siswa hasil utama', 'Siswa hasil belum nilai'])
            ->assertSee('Anda')
            ->assertDontSee('Siswa hasil kelas lain')
            ->assertSee('Menunggu penilaian')
            ->assertDontSee('Siswa jadwal tersembunyi')
            ->assertDontSee('100.00')
            ->assertSee('99.00')
            ->assertSee('85.00')
            ->assertDontSee('90.00');
    }

    public function test_hidden_results_cannot_open_a_ranking_and_feature_link_redirects_to_results(): void
    {
        $attempt = $this->createAttempt($this->student, $this->createSchedule(false), '75.00');

        $this->actingAs($this->student)
            ->get(route('portal.student-results.ranking', $attempt))
            ->assertNotFound();

        $this->get(route('portal.feature', ['feature' => 'exam-results']))
            ->assertRedirect(route('portal.student-results.index'));
    }

    private function createSchedule(bool $showResults): JadwalUjian
    {
        return JadwalUjian::query()->create([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $this->examType->id,
            'sesi_id' => $this->session->id,
            'waktu_mulai' => now()->subHour(),
            'waktu_selesai' => now(),
            'tampil_hasil' => $showResults,
            'status_aktif' => true,
        ]);
    }

    private function createAttempt(Pengguna $student, JadwalUjian $schedule, ?string $score): UjianPeserta
    {
        return UjianPeserta::query()->create([
            'jadwal_id' => $schedule->id,
            'siswa_id' => $student->id,
            'mulai_pada' => now()->subMinutes(45),
            'selesai_pada' => now()->subMinutes(5),
            'status' => 'Selesai',
            'nilai_akhir' => $score,
        ]);
    }

    private function createStudent(string $username, Kelas $class): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => str_replace('-', ' ', ucfirst($username)),
            'username' => $username,
            'password' => 'password',
            'kelas_id' => $class->id,
        ]);
    }
}
