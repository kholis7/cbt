<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\JawabanPeserta;
use App\Models\JadwalUjian;
use App\Models\JenisUjian;
use App\Models\Kelas;
use App\Models\Kejuruan;
use App\Models\Level;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RekapNilaiAdminTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Kelas $class;

    private Kelas $otherClass;

    private BankSoal $bank;

    private ButirSoal $objectiveQuestion;

    private ButirSoal $essayQuestion;

    private JenisUjian $examType;

    private SesiUjian $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Rekap',
            'username' => 'admin-rekap',
            'password' => 'password',
            'level_akses' => 'Admin',
        ]);
        $level = Level::query()->create(['kode' => 'XI-RKP', 'nama' => 'Kelas XI']);
        $program = Kejuruan::query()->create(['kode' => 'TKJ-RKP', 'nama' => 'Teknik Komputer']);
        $this->class = Kelas::query()->create([
            'kode' => 'XI-TKJ-RKP',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $program->id,
        ]);
        $this->otherClass = Kelas::query()->create([
            'kode' => 'XI-TKJ-RKP2',
            'nama' => 'XI TKJ 2',
            'level_id' => $level->id,
            'kejuruan_id' => $program->id,
        ]);
        $teacher = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Rekap',
            'username' => 'guru-rekap',
            'password' => 'password',
            'level_akses' => 'Guru',
        ]);
        $subject = MataPelajaran::query()->create([
            'kode_mapel' => 'RKP-MTK',
            'nama_mapel' => 'Matematika Rekap',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-RKP',
            'mapel_id' => $subject->id,
            'guru_id' => $teacher->id,
        ]);
        $this->objectiveQuestion = $this->bank->butirSoal()->create([
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Berapa hasil 2 + 2?</p>',
            'opsi_json' => ['options' => [['teks' => '4'], ['teks' => '5']]],
            'kunci_jawaban_json' => 0,
            'bobot_poin' => 1,
        ]);
        $this->essayQuestion = $this->bank->butirSoal()->create([
            'tipe_soal' => 'ESAI',
            'pertanyaan_html' => '<p>Jelaskan cara menghitungnya.</p>',
            'rubrik_esai' => 'Jelaskan proses.',
            'bobot_poin' => 2,
        ]);
        $this->examType = JenisUjian::query()->create(['kode' => 'RKP-PTS', 'nama' => 'PTS']);
        $this->session = SesiUjian::query()->create(['kode_sesi' => 'RKP-PAGI', 'nama_sesi' => 'Pagi']);
    }

    public function test_admin_can_filter_report_and_open_answer_sheet_and_essay_grading(): void
    {
        $schedule = $this->createSchedule(['ulang_kkm' => true]);
        $student = $this->createStudent('siswa-rekap', $this->class);
        $attempt = $this->createAttempt($student, $schedule, '60.00', true);
        $this->createAttempt(
            $this->createStudent('siswa-rekap-lain', $this->otherClass),
            $schedule,
            '88.00',
        );
        $this->createAttempt($this->createStudent('siswa-rekap-belum-selesai', $this->class), $schedule, null, false, 'Mengerjakan');
        $otherSubject = MataPelajaran::query()->create([
            'kode_mapel' => 'RKP-IPA',
            'nama_mapel' => 'IPA Rekap',
        ]);
        $otherBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-RKP-IPA',
            'mapel_id' => $otherSubject->id,
            'guru_id' => $this->bank->guru_id,
        ]);
        $otherSubjectSchedule = $this->createSchedule(['bank_soal_id' => $otherBank->id]);
        UjianPeserta::query()->create([
            'jadwal_id' => $otherSubjectSchedule->id,
            'siswa_id' => $this->createStudent('siswa-rekap-mapel-lain', $this->class)->id,
            'mulai_pada' => now()->subMinutes(50),
            'selesai_pada' => now()->subMinutes(5),
            'status' => 'Selesai',
            'nilai_akhir' => '91.00',
        ]);

        $this->actingAs($this->admin)
            ->get(route('portal.feature', ['feature' => 'reports']))
            ->assertRedirect(route('portal.reports.index'));

        $this->get(route('portal.reports.index'))
            ->assertOk()
            ->assertViewHas('attempts', fn ($attempts) => $attempts === null)
            ->assertSee('Klik Terapkan untuk menampilkan rekap nilai.')
            ->assertDontSee('Siswa rekap');

        $this->get(route('portal.reports.index', ['mapel_id' => '', 'kelas_id' => '', 'per_halaman' => 10]))
            ->assertOk()
            ->assertSee('Siswa rekap')
            ->assertSee('Siswa rekap mapel lain');

        $this->actingAs($this->admin)
            ->get(route('portal.reports.index', [
                'mapel_id' => $this->bank->mapel_id,
                'kelas_id' => $this->class->id,
                'per_halaman' => 25,
            ]))
            ->assertOk()
            ->assertSee('Siswa rekap')
            ->assertSee('Menunggu koreksi')
            ->assertSee('Unduh Excel (.xlsx)')
            ->assertDontSee('Siswa rekap lain')
            ->assertDontSee('Siswa rekap mapel lain')
            ->assertDontSee('Siswa rekap belum selesai');

        $this->get(route('portal.reports.answers.show', $attempt))
            ->assertOk()
            ->assertSee('Lembar Jawaban Peserta')
            ->assertSee('Berapa hasil 2 + 2?')
            ->assertSee('Jawaban peserta');

        $essayPage = $this->get(route('portal.reports.essays.show', $attempt))
            ->assertOk()
            ->assertSee('Jelaskan cara menghitungnya.')
            ->assertSee('Simpan Koreksi Esai');
        $essayPage->assertSee(route('portal.reports.essays.update', $attempt), false);

        $this->put(route('portal.reports.essays.update', $attempt), [
            'scores' => [$this->essayQuestion->id => '1.50'],
            'comments' => [$this->essayQuestion->id => 'Penjelasan cukup.'],
        ])->assertRedirect(route('portal.reports.essays.show', ['ujianPeserta' => $attempt->id, 'per_halaman' => 10]))
            ->assertSessionHas('status', 'Koreksi esai berhasil disimpan.');

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'nilai_esai' => '50.00',
            'nilai_akhir' => '110.00',
        ]);
        $this->assertDatabaseHas('jawaban_peserta', [
            'ujian_peserta_id' => $attempt->id,
            'butir_soal_id' => $this->essayQuestion->id,
            'catatan_guru' => 'Penjelasan cukup.',
        ]);
        $this->assertDatabaseHas('log_aktivitas', ['aktor' => $this->admin->nama]);
    }

    public function test_csv_export_is_excel_2010_friendly_and_exports_only_matching_completed_rows(): void
    {
        $schedule = $this->createSchedule();
        $student = $this->createStudent('siswa-csv', $this->class, [
            'nama' => '=HYPERLINK("https://example.invalid","Klik")',
            'no_peserta' => '=1+1',
        ]);
        $this->createAttempt($student, $schedule, '70.00', true);
        $this->createAttempt($this->createStudent('siswa-csv-lain', $this->otherClass), $schedule, '99.00', false);

        $response = $this->actingAs($this->admin)->get(route('portal.reports.export', [
            'mapel_id' => $this->bank->mapel_id,
            'kelas_id' => $this->class->id,
        ]))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString('.csv', (string) $response->headers->get('content-disposition'));
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBFsep=;\r\n", $csv);
        $this->assertStringContainsString('No Peserta";"Nama Siswa";Kelas;"Mata Pelajaran"', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('70.00', $csv);
        $this->assertStringNotContainsString('99.00', $csv);
        $this->assertStringContainsString("\r\n", $csv);
    }

    public function test_excel_export_preserves_scores_as_text(): void
    {
        $schedule = $this->createSchedule();
        $student = $this->createStudent('siswa-xlsx', $this->class, ['no_peserta' => '0012']);
        $attempt = $this->createAttempt($student, $schedule, '76.05', true);
        $attempt->update(['nilai_otomatis' => '60.00', 'nilai_esai' => '16.05']);
        $this->createAttempt($this->createStudent('siswa-xlsx-lain', $this->otherClass), $schedule, '99.00');

        $response = $this->actingAs($this->admin)->get(route('portal.reports.export.xlsx', [
            'mapel_id' => $this->bank->mapel_id,
            'kelas_id' => $this->class->id,
        ]))->assertOk();

        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $book->getActiveSheet();

        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertSame('0012', $sheet->getCell('A2')->getValue());
        foreach (['I2' => '60.00', 'J2' => '16.05', 'K2' => '76.05'] as $address => $value) {
            $this->assertSame($value, $sheet->getCell($address)->getValue());
            $this->assertSame('s', $sheet->getCell($address)->getDataType());
            $this->assertSame('@', $sheet->getStyle($address)->getNumberFormat()->getFormatCode());
        }
    }

    public function test_retry_resets_a_below_kkm_attempt_only_when_the_schedule_allows_it(): void
    {
        $eligibleSchedule = $this->createSchedule(['ulang_kkm' => true]);
        $eligible = $this->createAttempt($this->createStudent('siswa-ulang', $this->class), $eligibleSchedule, '60.00');

        $this->actingAs($this->admin)
            ->post(route('portal.reports.retry', $eligible))
            ->assertRedirect(route('portal.reports.index', ['mapel_id' => null, 'kelas_id' => null, 'per_halaman' => 10]))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $eligible->id,
            'status' => 'Mengerjakan',
            'mulai_pada' => null,
            'selesai_pada' => null,
            'nilai_akhir' => null,
        ]);
        $this->assertDatabaseMissing('jawaban_peserta', ['ujian_peserta_id' => $eligible->id]);

        $passing = $this->createAttempt(
            $this->createStudent('siswa-lulus', $this->class),
            $eligibleSchedule,
            '80.00',
            false,
        );
        $disabledSchedule = $this->createSchedule(['ulang_kkm' => false]);
        $disabled = $this->createAttempt(
            $this->createStudent('siswa-ulang-nonaktif', $this->class),
            $disabledSchedule,
            '60.00',
            false,
        );
        $pending = $this->createAttempt(
            $this->createStudent('siswa-ulang-esai-pending', $this->class),
            $eligibleSchedule,
            null,
            true,
        );

        $this->from(route('portal.reports.index'))
            ->post(route('portal.reports.retry', $passing))
            ->assertSessionHasErrors('ulang');
        $this->post(route('portal.reports.retry', $disabled))
            ->assertSessionHasErrors('ulang');
        $this->post(route('portal.reports.retry', $pending))
            ->assertSessionHasErrors('ulang');

        $this->assertDatabaseHas('ujian_peserta', ['id' => $passing->id, 'status' => 'Selesai']);
        $this->assertDatabaseHas('ujian_peserta', ['id' => $disabled->id, 'status' => 'Selesai']);
    }

    public function test_non_admin_cannot_access_report_or_exports(): void
    {
        $student = $this->createStudent('siswa-larang-rekap', $this->class);

        $this->actingAs($student)
            ->get(route('portal.reports.index'))
            ->assertForbidden();

        $this->get(route('portal.reports.export'))
            ->assertForbidden();

        $this->get(route('portal.reports.export.xlsx'))
            ->assertForbidden();
    }

    public function test_clearing_grades_preserves_answers_until_schedules_are_cleared(): void
    {
        $schedule = $this->createSchedule();
        $student = $this->createStudent('siswa-clear-grades', $this->class);
        $attempt = $this->createAttempt($student, $schedule, '75.00', true);
        $attempt->update(['nilai_esai' => '15.00']);
        $essay = $attempt->jawaban()->where('butir_soal_id', $this->essayQuestion->id)->firstOrFail();
        $essay->update(['skor_esai' => '15.00']);

        $page = route('portal.settings.clear-data.index');
        $url = route('portal.settings.clear-data.store');
        $confirmation = ['konfirmasi' => 'KOSONGKAN', 'konfirmasi_password' => 'password'];
        $this->actingAs($this->admin)->get($page)
            ->assertOk()->assertSee('Jadwal Ujian')->assertSee('Data Nilai');
        $this->from($page)->post($url, $confirmation + ['kategori' => ['nilai']])
            ->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertModelExists($schedule);
        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'status' => 'Selesai',
            'nilai_otomatis' => null,
            'nilai_esai' => null,
            'nilai_akhir' => null,
        ]);
        $this->assertNull($essay->fresh()->skor_esai);
        $this->assertSame(2, $attempt->jawaban()->count());

        $this->from($page)->post($url, $confirmation + ['kategori' => ['jenis_ujian', 'jadwal_ujian']])
            ->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertModelMissing($schedule);
        $this->assertModelMissing($attempt);
        $this->assertModelMissing($essay);
        $this->assertModelMissing($this->examType);
        $this->assertModelExists($student);
        $this->assertModelExists($this->bank);
    }

    private function createSchedule(array $overrides = []): JadwalUjian
    {
        return JadwalUjian::query()->create(array_replace([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $this->examType->id,
            'sesi_id' => $this->session->id,
            'waktu_mulai' => now()->subHours(2),
            'waktu_selesai' => now()->subHour(),
            'kkm' => 75,
            'status_aktif' => true,
        ], $overrides));
    }

    private function createAttempt(
        Pengguna $student,
        JadwalUjian $schedule,
        ?string $score,
        bool $includeEssay = false,
        string $status = 'Selesai',
    ): UjianPeserta {
        $questionIds = [$this->objectiveQuestion->id];
        if ($includeEssay) {
            $questionIds[] = $this->essayQuestion->id;
        }

        $attempt = UjianPeserta::query()->create([
            'jadwal_id' => $schedule->id,
            'siswa_id' => $student->id,
            'mulai_pada' => now()->subMinutes(50),
            'selesai_pada' => $status === 'Selesai' ? now()->subMinutes(5) : null,
            'soal_terpilih_json' => $questionIds,
            'status' => $status,
            'jumlah_benar' => 1,
            'jumlah_salah' => 0,
            'nilai_otomatis' => '60.00',
            'nilai_esai' => $includeEssay ? null : null,
            'nilai_akhir' => $score,
        ]);
        JawabanPeserta::query()->create([
            'ujian_peserta_id' => $attempt->id,
            'butir_soal_id' => $this->objectiveQuestion->id,
            'jawaban_json' => 0,
            'is_benar' => true,
        ]);
        if ($includeEssay) {
            JawabanPeserta::query()->create([
                'ujian_peserta_id' => $attempt->id,
                'butir_soal_id' => $this->essayQuestion->id,
                'jawaban_json' => ['teks' => 'Jawaban siswa untuk esai.'],
                'is_benar' => null,
            ]);
        }

        return $attempt;
    }

    private function createStudent(string $username, Kelas $class, array $overrides = []): Pengguna
    {
        return Pengguna::query()->create(array_replace([
            'peran' => 'siswa',
            'nama' => str_replace('-', ' ', ucfirst($username)),
            'username' => $username,
            'password' => 'password',
            'kelas_id' => $class->id,
            'no_peserta' => strtoupper($username),
        ], $overrides));
    }
}
