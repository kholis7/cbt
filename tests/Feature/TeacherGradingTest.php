<?php

namespace Tests\Feature;

use App\Exports\PenilaianGuruExport;
use App\Models\BankSoal;
use App\Models\ButirSoal;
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
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TeacherGradingTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $guru;

    private Pengguna $guruLain;

    private Pengguna $siswa;

    private BankSoal $bank;

    private JadwalUjian $jadwal;

    private UjianPeserta $attempt;

    private array $questions = [];

    private array $answers = [
        'PG' => 1,
        'PG_KOMPLEKS' => [0, 1],
        'BENAR_SALAH' => [true, false],
        'MENJODOHKAN' => [0, 1],
        'ISIAN_SINGKAT' => 'dhcp',
        'ESAI' => 'Penjelasan esai peserta.',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->guru = $this->createUser('guru', 'guru-koreksi');
        $this->guruLain = $this->createUser('guru', 'guru-koreksi-lain');

        $level = Level::query()->create(['kode' => 'XI-GRADE', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-GRADE', 'nama' => 'Teknik Komputer']);
        $kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-GRADE',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-GRADE',
            'nama_sesi' => 'Sesi Koreksi',
            'status_aktif' => true,
        ]);
        $this->siswa = $this->createUser('siswa', 'siswa-koreksi', [
            'kelas_id' => $kelas->id,
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
            'sesi_id' => $sesi->id,
            'no_peserta' => 'NIS-GRADE-001',
        ]);
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'JARKOM-GRADE',
            'nama_mapel' => 'Administrasi Jaringan',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-GRADE',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guru->id,
            'opsi_pg' => 4,
            'status_aktif' => true,
            'komposisi_json' => $this->composition(),
        ]);
        $this->bank->kelas()->attach($kelas);
        $this->createQuestions();
        $jenis = JenisUjian::query()->create([
            'kode' => 'PAS-GRADE',
            'nama' => 'PAS',
            'status_aktif' => true,
        ]);
        $this->jadwal = JadwalUjian::query()->create([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $jenis->id,
            'sesi_id' => $sesi->id,
            'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => now()->addHour(),
            'minimal_selesai_menit' => 0,
            'kkm' => 70,
            'acak_soal' => true,
            'acak_opsi' => true,
            'pakai_token' => false,
            'tampil_hasil' => true,
            'status_aktif' => true,
        ]);
        $this->attempt = UjianPeserta::query()->create([
            'jadwal_id' => $this->jadwal->id,
            'siswa_id' => $this->siswa->id,
        ]);
        $this->startAndSubmitAttempt();
    }

    public function test_submitting_exam_automatically_grades_five_objective_types_and_waits_for_essays(): void
    {
        $attempt = $this->attempt->fresh();

        $this->assertSame(30, $attempt->komposisi_nilai_json['PG']['weight']);
        $this->assertSame(4, $attempt->jumlah_benar);
        $this->assertSame(1, $attempt->jumlah_salah);
        $this->assertSame('70.00', $attempt->nilai_otomatis);
        $this->assertNull($attempt->nilai_esai);
        $this->assertNull($attempt->nilai_akhir);

        foreach (['PG', 'PG_KOMPLEKS', 'BENAR_SALAH', 'MENJODOHKAN', 'ISIAN_SINGKAT'] as $type) {
            $expected = $type === 'BENAR_SALAH' ? false : true;
            $answer = $attempt->jawaban()->where('butir_soal_id', $this->questions[$type]->id)->firstOrFail();
            $this->assertSame($expected, $answer->is_benar, $type);
        }

        $this->assertSame(7, $attempt->jawaban()->count());
    }

    public function test_teacher_can_grade_essays_partially_and_final_score_is_weighted_when_all_are_complete(): void
    {
        $this->actingAs($this->guru)
            ->get(route('portal.teacher-grading.essays.index'))
            ->assertOk()
            ->assertSee($this->siswa->nama)
            ->assertSee('0/2 dikoreksi');

        $this->get(route('portal.teacher-grading.essays.show', $this->attempt))
            ->assertOk()
            ->assertSee('Rubrik esai pertama')
            ->assertSee('Penjelasan esai peserta.');

        $this->put(route('portal.teacher-grading.essays.update', $this->attempt), [
            'scores' => [$this->questions['ESAI_1']->id => 1],
            'comments' => [$this->questions['ESAI_1']->id => 'Jawaban cukup baik.'],
        ])->assertRedirect(route('portal.teacher-grading.essays.show', $this->attempt));
        $this->assertNull($this->attempt->fresh()->nilai_akhir);
        $this->assertNull($this->attempt->fresh()->nilai_esai);

        $this->put(route('portal.teacher-grading.essays.update', $this->attempt), [
            'scores' => [$this->questions['ESAI_2']->id => 1.5],
            'comments' => [$this->questions['ESAI_2']->id => 'Penjelasan lengkap.'],
        ])->assertRedirect(route('portal.teacher-grading.essays.show', $this->attempt))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('jawaban_peserta', [
            'ujian_peserta_id' => $this->attempt->id,
            'butir_soal_id' => $this->questions['ESAI_1']->id,
            'skor_esai' => 1,
            'catatan_guru' => 'Jawaban cukup baik.',
        ]);
        $this->assertSame('12.50', $this->attempt->fresh()->nilai_esai);
        $this->assertSame('82.50', $this->attempt->fresh()->nilai_akhir);

        $this->get(route('portal.teacher-grading.essays.index'))
            ->assertOk()
            ->assertSee('Selesai');
    }

    public function test_essay_score_cannot_exceed_question_points_and_other_teachers_cannot_access_attempt(): void
    {
        $this->actingAs($this->guru)
            ->put(route('portal.teacher-grading.essays.update', $this->attempt), [
                'scores' => [$this->questions['ESAI_1']->id => 2.01],
            ])
            ->assertSessionHasErrors("scores.{$this->questions['ESAI_1']->id}");

        $this->actingAs($this->guruLain)
            ->get(route('portal.teacher-grading.essays.show', $this->attempt))
            ->assertNotFound();

        $this->assertNull($this->attempt->fresh()->jawaban()->where('butir_soal_id', $this->questions['ESAI_1']->id)->value('skor_esai'));
    }

    public function test_teacher_grade_list_is_scoped_and_exports_xlsx(): void
    {
        $this->actingAs($this->guru)
            ->get(route('portal.teacher-grading.grades.index'))
            ->assertOk()
            ->assertSee($this->siswa->nama)
            ->assertSee('Administrasi Jaringan')
            ->assertSee('70.00');

        $this->get(route('portal.teacher-grading.grades.show', $this->attempt))
            ->assertOk()
            ->assertSee('Lembar Jawaban Peserta')
            ->assertSee('Kunci jawaban');

        Excel::fake();
        $filename = 'rekap-nilai-guru-'.now()->format('Ymd-His').'.xlsx';
        $this->get(route('portal.teacher-grading.grades.export'))->assertOk();
        Excel::assertDownloaded($filename, function (PenilaianGuruExport $export): bool {
            $this->assertCount(1, $export->collection());

            return true;
        });

        $this->actingAs($this->guruLain)
            ->get(route('portal.teacher-grading.grades.index'))
            ->assertOk()
            ->assertDontSee($this->siswa->nama);
    }

    public function test_teacher_export_generates_an_xlsx_download(): void
    {
        $this->actingAs($this->guru);
        $filename = 'rekap-nilai-guru-'.now()->format('Ymd-His').'.xlsx';

        $response = $this->get(route('portal.teacher-grading.grades.export'))->assertOk();

        $this->assertStringContainsString($filename, $response->headers->get('content-disposition'));
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type'),
        );
    }

    public function test_non_teacher_cannot_access_teacher_grading_routes(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('portal.teacher-grading.grades.index'))
            ->assertForbidden();
    }

    public function test_homeroom_teacher_ledger_scopes_classes_and_separates_missing_and_absent_scores(): void
    {
        $class = $this->siswa->kelas;
        $class->update(['wali_kelas_id' => $this->guruLain->id]);
        $outside = $class->replicate();
        $outside->fill(['kode' => 'LUAR-LEGER', 'nama' => 'Kelas Luar', 'wali_kelas_id' => $this->guru->id])->save();
        $absent = $this->createUser('siswa', 'siswa-absen-leger', ['kelas_id' => $class->id]);
        $unassigned = $this->createUser('siswa', 'siswa-tanpa-jadwal-leger', ['kelas_id' => $class->id]);
        $this->createUser('siswa', 'siswa-luar-leger', ['kelas_id' => $outside->id]);
        $absence = $this->jadwal->peserta()->create(['siswa_id' => $absent->id]);

        $route = 'portal.teacher-grading.ledger.index';
        $export = 'portal.teacher-grading.ledger.export';
        $this->actingAs($this->siswa)->get(route($route))->assertForbidden();
        $this->get(route($export))->assertForbidden();
        $this->actingAs($this->guruLain)->get(route($route, ['kelas_id' => $outside->id]))->assertForbidden();
        $this->get(route($export, ['kelas_id' => $outside->id]))->assertForbidden();
        $this->get(route($route))->assertOk()->assertSee('Leger Nilai')
            ->assertDontSee('id="leger-kelas"', false)
            ->assertSeeInOrder(['Nama Siswa', 'JARKOM-GRADE', 'Kode Mapel', 'Nama Mapel', 'JARKOM-GRADE', 'Administrasi Jaringan'])
            ->assertViewHas('scores', [])
            ->assertDontSee('Siswa Luar Leger', false);

        $this->travel(2)->hours();
        $subjectId = $this->bank->mapel_id;
        $this->get(route($route))->assertOk()->assertViewHas('scores', [$absent->id => [$subjectId => 0]]);

        $this->attempt->update(['nilai_akhir' => 83.5]);
        $second = $outside->replicate();
        $second->fill(['kode' => 'KEDUA-LEGER', 'nama' => 'Kelas Binaan Kedua', 'wali_kelas_id' => $this->guruLain->id])->save();
        $this->get(route($route, ['kelas_id' => $class->id]))->assertOk()
            ->assertSee('id="leger-kelas"', false)
            ->assertSee('Kelas Binaan Kedua')
            ->assertDontSee('Kelas Luar')
            ->assertViewHas('scores', fn ($scores) => $scores[$this->siswa->id][$subjectId] === '83.50'
                && $scores[$absence->siswa_id][$subjectId] === 0 && ! isset($scores[$unassigned->id]));

        $this->siswa->update(['no_peserta' => '0001']);
        $response = $this->get(route($export, ['kelas_id' => $class->id, 'jenis_ujian_id' => $this->jadwal->jenis_ujian_id]))
            ->assertOk()->assertDownload('leger-nilai-kelas-'.$class->id.'.xlsx');
        Cell::setValueBinder(new DefaultValueBinder);
        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $book->getActiveSheet();
        $this->assertSame($class->nama, $sheet->getCell('B1')->getValue());
        $this->assertSame('JARKOM-GRADE', $sheet->getCell('C3')->getValue());

        $rows = collect($sheet->rangeToArray('A4:C6', null, false, false))->keyBy(1);
        $this->assertSame('0001', $rows[$this->siswa->nama][0]);
        $this->assertEquals(83.5, $rows[$this->siswa->nama][2]);
        $this->assertSame('n', $sheet->getCell('C5')->getDataType());
        $this->assertSame('0.00', $sheet->getStyle('C5')->getNumberFormat()->getFormatCode());
        $this->assertSame('s', $sheet->getCell('A5')->getDataType());
        $this->assertEquals(0, $rows[$absent->nama][2]);
        $this->assertSame('n', $sheet->getCell('C4')->getDataType());
        $this->assertSame('-', $rows[$unassigned->nama][2]);
        $this->assertSame('Nama Mapel', $sheet->getCell('B7')->getValue());
        $this->assertSame('Administrasi Jaringan', $sheet->getCell('B8')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_curriculum_deputy_can_view_and_export_all_classes_without_being_homeroom_teacher(): void
    {
        $class = $this->siswa->kelas;
        $second = $class->replicate();
        $second->fill(['kode' => 'KURIKULUM-2', 'nama' => 'Kelas Kurikulum Dua'])->save();
        $admin = $this->createUser('admin', 'admin-kurikulum');

        $this->actingAs($admin)->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'Sekolah Tes', 'wakasek_kurikulum_id' => $this->siswa->id,
        ])->assertSessionHasErrors('wakasek_kurikulum_id');
        $this->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'Sekolah Tes', 'wakasek_kurikulum_id' => $this->guruLain->id,
        ])->assertRedirect(route('portal.settings.school-identity.edit'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('identitas_sekolah', ['id' => 1, 'wakasek_kurikulum_id' => $this->guruLain->id]);

        $this->actingAs($this->guruLain->fresh())->get(route('portal.teacher-grading.ledger.index', ['kelas_id' => $class->id]))
            ->assertOk()->assertSee('Kelas Kurikulum Dua')->assertSee($this->siswa->nama);
        $this->get(route('portal.teacher-grading.ledger.export', ['kelas_id' => $second->id]))
            ->assertDownload('leger-nilai-kelas-'.$second->id.'.xlsx');
        $this->actingAs($this->guru)->get(route('portal.teacher-grading.ledger.index', ['kelas_id' => $class->id]))
            ->assertForbidden();

        $this->actingAs($admin)->put(route('portal.settings.school-identity.update'), [
            'nama_sekolah' => 'Sekolah Tes', 'wakasek_kurikulum_id' => '',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->guruLain->fresh())->get(route('portal.teacher-grading.ledger.export', ['kelas_id' => $class->id]))
            ->assertForbidden();
    }

    private function startAndSubmitAttempt(): void
    {
        $this->actingAs($this->siswa);
        $this->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.show', $this->attempt));
        $this->bank->update(['komposisi_json' => [
            'PG' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'PG_KOMPLEKS' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'BENAR_SALAH' => ['created' => 1, 'shown' => 1, 'weight' => 30],
            'MENJODOHKAN' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'ISIAN_SINGKAT' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'ESAI' => ['created' => 2, 'shown' => 2, 'weight' => 30],
        ]]);

        foreach ($this->questions as $type => $question) {
            $answer = $type === 'ESAI_1' || $type === 'ESAI_2'
                ? $this->answers['ESAI']
                : $this->answers[$type];
            $this->postJson(route('portal.student-exams.answer.save', $this->attempt), [
                'butir_soal_id' => $question->id,
                'jawaban' => $answer,
                'is_ragu' => false,
            ])->assertOk();
        }

        $this->postJson(route('portal.student-exams.submit', $this->attempt))
            ->assertOk()
            ->assertJson(['status' => 'finished']);
    }

    private function createQuestions(): void
    {
        $fixtures = [
            'PG' => ['opsi_json' => ['options' => [['teks' => 'Opsi A'], ['teks' => 'Opsi B']]], 'kunci_jawaban_json' => 1],
            'PG_KOMPLEKS' => ['opsi_json' => ['options' => [['teks' => 'Opsi A'], ['teks' => 'Opsi B']]], 'kunci_jawaban_json' => [0, 1]],
            'BENAR_SALAH' => ['opsi_json' => ['statements' => [['teks' => 'Pernyataan satu'], ['teks' => 'Pernyataan dua']]], 'kunci_jawaban_json' => [true, true]],
            'MENJODOHKAN' => ['opsi_json' => ['kiri' => ['CPU', 'RAM'], 'kanan' => ['Prosesor', 'Memori']], 'kunci_jawaban_json' => [0, 1]],
            'ISIAN_SINGKAT' => ['opsi_json' => null, 'kunci_jawaban_json' => ['jawaban' => 'DHCP']],
            'ESAI_1' => ['tipe_soal' => 'ESAI', 'opsi_json' => null, 'kunci_jawaban_json' => null, 'rubrik_esai' => 'Rubrik esai pertama'],
            'ESAI_2' => ['tipe_soal' => 'ESAI', 'opsi_json' => null, 'kunci_jawaban_json' => null, 'rubrik_esai' => 'Rubrik esai kedua'],
        ];

        foreach ($fixtures as $key => $attributes) {
            $this->questions[$key] = ButirSoal::query()->create(array_merge([
                'bank_soal_id' => $this->bank->id,
                'tipe_soal' => str_starts_with($key, 'ESAI') ? 'ESAI' : $key,
                'pertanyaan_html' => '<p>Pertanyaan '.$key.'</p>',
                'bobot_poin' => 2,
            ], $attributes));
        }
    }

    private function composition(): array
    {
        return [
            'PG' => ['created' => 1, 'shown' => 1, 'weight' => 30],
            'PG_KOMPLEKS' => ['created' => 1, 'shown' => 1, 'weight' => 20],
            'BENAR_SALAH' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'MENJODOHKAN' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'ISIAN_SINGKAT' => ['created' => 1, 'shown' => 1, 'weight' => 10],
            'ESAI' => ['created' => 2, 'shown' => 2, 'weight' => 20],
        ];
    }

    private function createUser(string $role, string $username, array $attributes = []): Pengguna
    {
        return Pengguna::query()->create(array_replace([
            'peran' => $role,
            'nama' => ucfirst($role).' '.str_replace('-', ' ', $username),
            'username' => $username,
            'password' => 'password',
            'level_akses' => $role === 'guru' ? 'Guru' : null,
        ], $attributes));
    }
}
