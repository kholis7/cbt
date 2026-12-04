<?php

namespace Tests\Feature;

use App\Exports\CetakNilaiExport;
use App\Models\BankSoal;
use App\Models\IdentitasSekolah;
use App\Models\JadwalUjian;
use App\Models\JawabanPeserta;
use App\Models\JenisUjian;
use App\Models\Kelas;
use App\Models\Kejuruan;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class CetakUjianTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Kelas $class;

    private Ruangan $room;

    private SesiUjian $session;

    private JadwalUjian $schedule;

    private BankSoal $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = $this->createUser('admin', 'admin-cetak', ['level_akses' => 'Admin']);
        $level = Level::query()->create(['kode' => 'XI-CTK', 'nama' => 'Kelas XI']);
        $program = Kejuruan::query()->create(['kode' => 'TKJ-CTK', 'nama' => 'Teknik Komputer']);
        $this->class = Kelas::query()->create([
            'kode' => 'XI-TKJ-CTK',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $program->id,
        ]);
        $this->room = Ruangan::query()->create([
            'kode_ruang' => 'R-CTK',
            'nama_ruang' => 'Ruang 1',
            'kapasitas' => 30,
        ]);
        $this->session = SesiUjian::query()->create([
            'kode_sesi' => 'S-CTK',
            'nama_sesi' => 'Sesi Pagi',
        ]);
        $teacher = $this->createUser('guru', 'guru-cetak', ['level_akses' => 'Guru']);
        $subject = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-CTK',
            'nama_mapel' => 'Matematika',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-CTK',
            'mapel_id' => $subject->id,
            'guru_id' => $teacher->id,
        ]);
        $this->bank->butirSoal()->create([
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Soal cetak.</p>',
            'opsi_json' => ['options' => [['teks' => 'A']]],
            'kunci_jawaban_json' => 0,
            'bobot_poin' => 1,
        ]);
        $examType = JenisUjian::query()->create([
            'kode' => 'PTS-CTK',
            'nama' => 'PTS',
            'status_aktif' => true,
        ]);
        $this->schedule = JadwalUjian::query()->create([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $examType->id,
            'sesi_id' => $this->session->id,
            'waktu_mulai' => today()->setTime(8, 0),
            'waktu_selesai' => today()->setTime(10, 0),
            'lama_menit' => 120,
            'kkm' => 75,
            'status_aktif' => true,
        ]);
        IdentitasSekolah::query()->create([
            'nama_sekolah' => 'SMKS YAPIIM',
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
            'kota' => 'Indramayu',
            'nama_kepsek' => 'Kepala Sekolah',
            'nama_proktor' => 'Proktor CBT',
        ]);
    }

    public function test_attendance_filter_prints_only_selected_room_students_with_required_copy_and_signature_details(): void
    {
        $student = $this->createStudent('siswa-cetak-hadir', $this->room);
        $otherRoom = Ruangan::query()->create([
            'kode_ruang' => 'R-CTK2',
            'nama_ruang' => 'Ruang 2',
            'kapasitas' => 30,
        ]);
        $otherStudent = $this->createStudent('siswa-cetak-ruang-lain', $otherRoom);
        $this->createAttempt($student, true);
        $this->createAttempt($otherStudent, false);

        $this->actingAs($this->admin)
            ->get(route('portal.print.attendance', [
                'jadwal_id' => $this->schedule->id,
                'ruangan_id' => $this->room->id,
            ]))
            ->assertOk()
            ->assertSee('id="portal-sidebar"', false)
            ->assertSee('id="portal-header"', false)
            ->assertSee('Daftar Hadir Peserta')
            ->assertSeeInOrder(['Logo contoh Tut Wuri Handayani', 'Daftar Hadir Peserta', 'Logo sekolah YP'])
            ->assertSee('NIS-SISWA-CETAK-HADIR')
            ->assertSee('Tanda Tangan')
            ->assertSee('Dibuat rangkap 3 (tiga)')
            ->assertSee('ID SERVER')
            ->assertSee('Username')
            ->assertSee('Jumlah Peserta yang Seharusnya Hadir')
            ->assertSee('signature-cell left">1.', false)
            ->assertSee('Proktor CBT')
            ->assertSee('( ........................................ )')
            ->assertDontSee('( Nama Pengawas )')
            ->assertDontSee('NIS-SISWA-CETAK-RUANG-LAIN')
            ->assertSee('Cetak Semua Daftar Hadir');
    }

    public function test_attendance_prints_the_assigned_supervisor_name(): void
    {
        $this->schedule->update(['pengawas_id' => $this->bank->guru_id]);
        $this->createAttempt($this->createStudent('siswa-cetak-pengawas', $this->room), true);

        $this->actingAs($this->admin)->get(route('portal.print.attendance', ['jadwal_id' => $this->schedule->id]))
            ->assertOk()
            ->assertSee('( '.$this->bank->guru->nama.' )')
            ->assertDontSee('( ........................................ )');
    }

    public function test_attendance_all_filters_groups_registered_students_by_schedule_room_and_class(): void
    {
        $otherClass = $this->class->replicate();
        $otherClass->fill(['kode' => 'X-CTK', 'nama' => 'X TKJ']);
        $otherClass->save();
        $otherRoom = Ruangan::create(['kode_ruang' => 'R-CTK-2', 'nama_ruang' => 'Ruang 2']);
        $emptyRoom = Ruangan::create(['kode_ruang' => 'R-CTK-3', 'nama_ruang' => 'Ruang 3']);
        $first = $this->createStudent('siswa-satu', $this->room);
        $second = $this->createStudent('siswa-dua', $this->room, ['kelas_id' => $otherClass->id]);
        $third = $this->createStudent('siswa-tiga', $otherRoom);
        $unregistered = $this->createStudent('siswa-tidak-terdaftar', $emptyRoom);

        foreach ([$first, $second, $third] as $student) {
            $this->createAttempt($student, false);
        }

        $emptySchedule = $this->schedule->replicate();
        $emptySchedule->waktu_mulai = $this->schedule->waktu_mulai->copy()->addDay();
        $emptySchedule->waktu_selesai = $this->schedule->waktu_selesai->copy()->addDay();
        $emptySchedule->save();

        $this->actingAs($this->admin)->get(route('portal.print.attendance'))
            ->assertOk()->assertDontSee($first->no_peserta)->assertDontSee('Cetak Semua Daftar Hadir');

        $response = $this->get(route('portal.print.attendance', ['tampilkan' => 1]))
            ->assertOk()
            ->assertDontSee($unregistered->no_peserta)
            ->assertDontSee('Ruang 3</td>', false)
            ->assertDontSee('Semua Ruang</td>', false)
            ->assertSee('Cetak Semua Daftar Hadir');

        $sheets = $response->viewData('sheets');
        $this->assertCount(3, $sheets);
        $this->assertEqualsCanonicalizing([
            [$this->schedule->id, $this->room->nama_ruang, $this->class->nama, [$first->id]],
            [$this->schedule->id, $this->room->nama_ruang, $otherClass->nama, [$second->id]],
            [$this->schedule->id, $otherRoom->nama_ruang, $this->class->nama, [$third->id]],
        ], $sheets->map(fn ($sheet) => [
            $sheet['schedule']->id,
            $sheet['roomName'],
            $sheet['className'],
            $sheet['participants']->pluck('siswa_id')->all(),
        ])->all());
        $response->assertDontSee('<tr><td>KELAS</td>', false);
    }

    public function test_minutes_and_grade_print_pages_render_schedule_participants_and_signatures(): void
    {
        Carbon::setTestNow('2026-11-28 12:05:46');
        $student = $this->createStudent('siswa-cetak-nilai', $this->room);
        $attempt = $this->createAttempt($student, true);

        $this->actingAs($this->admin)
            ->get(route('portal.print.minutes', ['jadwal_id' => $this->schedule->id]))
            ->assertOk()
            ->assertSee('Berita Acara Pelaksanaan Ujian')
            ->assertSee('Peserta menyelesaikan ujian')
            ->assertSee('Catatan / Kejadian Selama Ujian')
            ->assertSee('Kepala Sekolah');

        $this->get(route('portal.print.grades', ['jadwal_id' => $this->schedule->id]))
            ->assertOk()
            ->assertSee('Daftar Nilai Peserta Ujian')
            ->assertSee('NIS-SISWA-CETAK-NILAI')
            ->assertSee('Non-Esai')
            ->assertSee('75.00')
            ->assertSee('Unduh Excel (.xlsx)');

        Excel::fake();
        $filename = 'nilai-ujian-'.$this->schedule->id.'-'.now()->format('Ymd-His').'.xlsx';
        $this->get(route('portal.print.grades.export', ['schedule' => $this->schedule->id]))
            ->assertOk();
        Excel::assertDownloaded(
            $filename,
            fn (CetakNilaiExport $export) => $export->collection()->contains('id', $attempt->id),
        );
    }

    public function test_card_printing_filters_active_students_and_displays_school_identity_and_signature(): void
    {
        $this->createStudent('siswa-kartu', $this->room, ['password_tampil' => 'kata-sandi-kartu-uji']);
        $this->createStudent('siswa-kartu-nonaktif', $this->room, ['status_aktif' => 'Tidak Aktif']);

        $this->actingAs($this->admin)
            ->get(route('portal.print.cards', [
                'kelas_id' => $this->class->id,
                'ruangan_id' => $this->room->id,
                'sesi_id' => $this->session->id,
            ]))
            ->assertOk()
            ->assertSee('id="portal-sidebar"', false)
            ->assertSee('id="portal-header"', false)
            ->assertSee('Cetak Kartu Peserta Ujian')
            ->assertSee('PTS')
            ->assertSee('SMKS YAPIIM')
            ->assertSeeInOrder(['Logo contoh Tut Wuri Handayani', 'KARTU PESERTA', '<strong>PTS</strong>', 'SMKS YAPIIM', 'TAHUN PELAJARAN 2026/2027', 'Logo sekolah YP'], false)
            ->assertSee('NIS-SISWA-KARTU')
            ->assertSee($this->class->nama.' / '.$this->room->nama_ruang)
            ->assertSeeInOrder(['No. Peserta', 'Nama Lengkap', 'Kelas / Ruang', 'Kepala Sekolah'])
            ->assertDontSee('<td>Username</td>', false)
            ->assertDontSee('<td>Password</td>', false)
            ->assertDontSee('kata-sandi-kartu-uji')
            ->assertSee('Kepala Sekolah')
            ->assertDontSee('NIS-SISWA-KARTU-NONAKTIF')
            ->assertSee('Cetak Semua Kartu');
    }

    public function test_login_cards_and_schedule_backs_use_same_class_order_and_keep_credentials_separate(): void
    {
        $first = $this->createStudent('siswa-a-jadwal', $this->room, ['password_tampil' => 'kata-sandi-kartu-uji']);
        $second = $this->createStudent('siswa-b-jadwal', $this->room);
        $otherClass = $this->class->replicate();
        $otherClass->fill(['kode' => 'XI-CETAK-JADWAL', 'nama' => 'Kelas Tanpa Jadwal'])->save();
        $third = $this->createStudent('siswa-c-jadwal', $this->room, ['kelas_id' => $otherClass->id]);
        $this->bank->kelas()->attach($this->class);

        $sameDay = $this->schedule->replicate();
        $sameDay->waktu_mulai = $this->schedule->waktu_selesai->copy()->addMinutes(30);
        $sameDay->waktu_selesai = $sameDay->waktu_mulai->copy()->addHour();
        $sameDay->save();

        foreach (range(1, 8) as $day) {
            $schedule = $this->schedule->replicate();
            $schedule->waktu_mulai = $this->schedule->waktu_mulai->copy()->addDays($day);
            $schedule->waktu_selesai = $this->schedule->waktu_selesai->copy()->addDays($day);
            $schedule->save();
        }

        $expectedIds = [$first->id, $second->id, $third->id];
        $this->actingAs($this->admin)->get(route('portal.print.login-cards', ['tampilkan' => 1]))
            ->assertOk()
            ->assertViewHas('students', fn ($students) => $students->modelKeys() === $expectedIds)
            ->assertSee('KARTU LOGIN')
            ->assertSeeInOrder(['Username', $first->username, 'Password', 'kata-sandi-kartu-uji']);

        $response = $this->get(route('portal.print.schedule-cards', ['tampilkan' => 1]))
            ->assertOk()
            ->assertViewHas('students', fn ($students) => $students->modelKeys() === $expectedIds)
            ->assertViewHas('classSchedules', fn ($schedules) => $schedules->get($this->class->id)->count() === 10
                && ! $schedules->has($otherClass->id))
            ->assertSeeInOrder(['TANGGAL', 'MATA PELAJARAN', 'WAKTU', 'Matematika'])
            ->assertSee('Belum ada jadwal ujian untuk kelas ini.')
            ->assertDontSee('kata-sandi-kartu-uji');

        $response->assertSee('font-family: Cambria, Georgia, serif; font-size: 9px;', false);
        $this->assertSame(2, substr_count($response->getContent(), 'class="schedule-tables split"'));
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $rows = $xpath->query('(//article[contains(@class, "schedule-card")])[1]//tbody/tr');
        $this->assertCount(10, $rows);
        $this->assertSame($this->schedule->waktu_mulai->format('d/m/y'), $xpath->evaluate('string(./td[@rowspan="2"])', $rows->item(0)));
        $this->assertSame('- Matematika', $xpath->evaluate('string(./td[1])', $rows->item(1)));
        $this->assertStringContainsString('10.30', $xpath->evaluate('string(./td[2])', $rows->item(1)));
    }

    public function test_seating_chart_keeps_classes_in_alternating_columns_and_separates_room_and_session(): void
    {
        $otherClass = $this->class->replicate();
        $otherClass->fill(['kode' => 'XI-DENAH', 'nama' => 'Kelas Denah Kedua'])->save();
        $otherSession = SesiUjian::create(['kode_sesi' => 'S-DENAH', 'nama_sesi' => 'Sesi Denah Dua']);
        $otherRoom = Ruangan::create(['kode_ruang' => 'R-DENAH', 'nama_ruang' => 'Ruang Denah Dua']);
        $photo = 'foto-siswa/denah.png';

        foreach (range(1, 5) as $number) {
            $this->createStudent("denah-a-{$number}", $this->room, ['foto_path' => $photo]);
            $this->createStudent("denah-b-{$number}", $this->room, ['kelas_id' => $otherClass->id]);
        }
        $this->createStudent('denah-sesi-lain', $this->room, ['sesi_id' => $otherSession->id]);
        $this->createStudent('denah-ruang-lain', $otherRoom);
        $this->createStudent('denah-nonaktif', $this->room, ['status_aktif' => 'Tidak Aktif']);

        $url = route('portal.print.seating-chart');
        $this->actingAs($this->bank->guru)->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk()->assertViewHas('charts', fn ($charts) => $charts->isEmpty());
        $this->get(route('portal.print.seating-chart', ['tampilkan' => 1]))
            ->assertOk()->assertViewHas('charts', fn ($charts) => $charts->count() === 3);

        $response = $this->get(route('portal.print.seating-chart', [
            'ruangan_id' => $this->room->id,
            'sesi_id' => $this->session->id,
        ]))->assertOk()
            ->assertSeeInOrder(['DENAH TEMPAT DUDUK PESERTA PTS', 'SMKS YAPIIM', 'TAHUN PELAJARAN 2026/2027', 'PENGAWAS', asset('storage/'.$photo), 'NIS-DENAH-A-1'])
            ->assertDontSee('Depan Ruang')
            ->assertDontSee('NIS-DENAH-SESI-LAIN')
            ->assertDontSee('NIS-DENAH-RUANG-LAIN')
            ->assertDontSee('NIS-DENAH-NONAKTIF');

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertCount(6, $xpath->query('//table[@class="seating-grid"]//tr'));
        $this->assertCount(36, $xpath->query('//table[@class="seating-grid"]//td'));
        $this->assertCount(0, $xpath->query('//table[@class="seating-grid"]//th'));

        $charts = $response->viewData('charts');
        $this->assertCount(1, $charts);
        $rows = $charts->first()['rows'];
        $this->assertSame([
            ['denah-a-1', 'denah-b-1', 'denah-a-2', 'denah-b-2', 'denah-a-3', 'denah-b-3'],
            ['denah-a-4', 'denah-b-4', 'denah-a-5', 'denah-b-5', null, null],
        ], array_map(fn ($row) => array_map(fn ($student) => $student?->no_peserta === null
            ? null
            : strtolower(substr($student->no_peserta, 4)), $row), array_slice($rows, 0, 2)));

        $this->room->update(['denah_kolom' => 4, 'denah_baris' => 3]);
        $filters = ['ruangan_id' => $this->room->id, 'sesi_id' => $this->session->id];
        $configured = $this->get(route('portal.print.seating-chart', $filters))
            ->assertOk()
            ->assertSee('Cetak Denah')
            ->viewData('charts')->sole();
        $this->assertSame([4, 4, 4], array_map('count', $configured['rows']));
        $this->assertTrue($configured['overflow']->isEmpty());

        $this->room->update(['denah_baris' => 2]);
        $overflow = $this->get(route('portal.print.seating-chart', $filters))
            ->assertOk()
            ->assertSee('memiliki 8 kursi untuk 10 peserta')
            ->assertDontSee('onclick="printDocument()"', false)
            ->viewData('charts')->sole();
        $this->assertCount(2, $overflow['overflow']);

        $thirdClass = $this->class->replicate();
        $thirdClass->kode = 'XI-CETAK-DENAH-3';
        $thirdClass->nama = 'Kelas Denah Ketiga';
        $thirdClass->save();
        $this->createStudent('denah-c-1', $this->room, ['kelas_id' => $thirdClass->id]);
        $this->room->update(['denah_baris' => 3]);

        $threeClasses = $this->get(route('portal.print.seating-chart', $filters))
            ->assertOk()
            ->assertSee('Cetak Denah')
            ->viewData('charts')->sole();
        $this->assertSame(11, collect($threeClasses['rows'])->collapse()->filter()->count());
    }

    public function test_card_printing_groups_six_cards_per_a4_sheet_without_mixing_classes(): void
    {
        foreach (range(1, 9) as $number) {
            $this->createStudent("siswa-a4-{$number}", $this->room);
        }
        $otherClass = $this->class->replicate();
        $otherClass->kode = 'XI-CETAK-2';
        $otherClass->nama = 'Kelas Cetak Kedua';
        $otherClass->save();
        $this->createStudent('siswa-kelas-kedua', $this->room, ['kelas_id' => $otherClass->id]);

        $response = $this->actingAs($this->admin)
            ->get(route('portal.print.cards', ['tampilkan' => 1]))
            ->assertOk()
            ->assertSee('size: A4 portrait; margin: 10mm;', false)
            ->assertSee('grid-template-columns: repeat(2, 93mm);', false)
            ->assertSee('grid-auto-rows: 70mm;', false)
            ->assertSee('gap: 12mm 4mm;', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $sheets = $xpath->query('//div[@class="participant-sheet"]');
        $this->assertCount(3, $sheets);
        $this->assertCount(6, $xpath->query('./article', $sheets->item(0)));
        $this->assertCount(3, $xpath->query('./article', $sheets->item(1)));
        $this->assertCount(1, $xpath->query('./article', $sheets->item(2)));
        $this->assertStringContainsString('Kelas Cetak Kedua', $sheets->item(2)->parentNode->textContent);
    }

    public function test_schedule_grade_export_is_a_real_xlsx_download_for_office_2010(): void
    {
        Carbon::setTestNow('2026-11-28 12:05:46');
        $this->createAttempt($this->createStudent('siswa-cetak-xlsx', $this->room), true);
        $filename = 'nilai-ujian-'.$this->schedule->id.'-'.now()->format('Ymd-His').'.xlsx';

        $response = $this->actingAs($this->admin)
            ->get(route('portal.print.grades.export', ['schedule' => $this->schedule->id]))
            ->assertOk();

        $this->assertStringContainsString($filename, $response->headers->get('content-disposition'));
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type'),
        );
    }

    public function test_print_pages_are_admin_only_and_cards_list_all_active_students_without_filters(): void
    {
        $student = $this->createStudent('siswa-cetak-akses', $this->room);
        $inactive = $this->createStudent('siswa-kartu-nonaktif', $this->room);
        $inactive->update(['status_aktif' => 'Tidak Aktif']);

        $this->actingAs($this->admin)
            ->get(route('portal.feature', ['feature' => 'print-attendance']))
            ->assertRedirect(route('portal.print.attendance'));

        $this->actingAs($student)
            ->get(route('portal.print.attendance'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('portal.print.cards'))
            ->assertOk()
            ->assertDontSee($student->no_peserta)
            ->assertDontSee('Cetak Semua Kartu');
        $this->get(route('portal.print.cards', ['tampilkan' => 1, 'kelas_id' => '', 'ruangan_id' => '', 'sesi_id' => '']))
            ->assertOk()
            ->assertSee($student->no_peserta)
            ->assertDontSee($inactive->no_peserta)
            ->assertSee('Cetak Semua Kartu');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createAttempt(Pengguna $student, bool $started): UjianPeserta
    {
        $attempt = UjianPeserta::query()->create([
            'jadwal_id' => $this->schedule->id,
            'siswa_id' => $student->id,
            'mulai_pada' => $started ? now()->subMinutes(30) : null,
            'selesai_pada' => $started ? now()->subMinutes(2) : null,
            'status' => $started ? 'Selesai' : 'Mengerjakan',
            'nilai_otomatis' => $started ? '75.00' : null,
            'nilai_akhir' => $started ? '75.00' : null,
        ]);
        if ($started) {
            $question = $this->bank->butirSoal()->firstOrFail();
            JawabanPeserta::query()->create([
                'ujian_peserta_id' => $attempt->id,
                'butir_soal_id' => $question->id,
                'jawaban_json' => 0,
                'is_benar' => true,
            ]);
        }

        return $attempt;
    }

    private function createStudent(string $username, Ruangan $room, array $overrides = []): Pengguna
    {
        return Pengguna::query()->create(array_replace([
            'peran' => 'siswa',
            'nama' => str_replace('-', ' ', ucfirst($username)),
            'username' => $username,
            'password' => 'password',
            'status_aktif' => 'Aktif',
            'kelas_id' => $this->class->id,
            'level_id' => $this->class->level_id,
            'kejuruan_id' => $this->class->kejuruan_id,
            'ruangan_id' => $room->id,
            'sesi_id' => $this->session->id,
            'no_peserta' => 'NIS-'.strtoupper($username),
        ], $overrides));
    }

    private function createUser(string $role, string $username, array $overrides = []): Pengguna
    {
        return Pengguna::query()->create(array_replace([
            'peran' => $role,
            'nama' => ucfirst($role).' '.str_replace('-', ' ', $username),
            'username' => $username,
            'password' => 'password',
        ], $overrides));
    }
}
