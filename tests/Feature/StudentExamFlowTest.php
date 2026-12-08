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
use App\Services\BankSoalMedia;
use App\Services\UjianSiswaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentExamFlowTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $siswa;

    private Pengguna $siswaLain;

    private BankSoal $bank;

    private JadwalUjian $jadwal;

    private JenisUjian $jenis;

    private SesiUjian $sesi;

    private array $questions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $guru = $this->createUser('guru', 'guru-exam');
        $level = Level::query()->create(['kode' => 'XI-EX', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-EX', 'nama' => 'Teknik Komputer']);
        $kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-EX',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $this->sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-EX',
            'nama_sesi' => 'Sesi Ujian',
            'status_aktif' => true,
        ]);
        $this->siswa = $this->createUser('siswa', 'siswa-exam', [
            'kelas_id' => $kelas->id,
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
            'sesi_id' => $this->sesi->id,
            'no_peserta' => 'NIS-EX-001',
        ]);
        $this->siswaLain = $this->createUser('siswa', 'siswa-exam-lain');
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-EX',
            'nama_mapel' => 'Matematika Ujian',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-EX',
            'mapel_id' => $mapel->id,
            'guru_id' => $guru->id,
            'opsi_pg' => 4,
            'status_aktif' => true,
            'komposisi_json' => $this->composition(),
        ]);
        $this->bank->kelas()->attach($kelas);
        $this->createQuestions();
        $this->jenis = JenisUjian::query()->create([
            'kode' => 'PTS-EX',
            'nama' => 'PTS',
            'status_aktif' => true,
        ]);
        $this->jadwal = $this->createSchedule();
    }

    public function test_student_room_shows_only_today_and_completed_schedules_without_exposing_token(): void
    {
        $this->createParticipant($this->jadwal);
        $tomorrow = $this->createSchedule([
            'kode_bank' => 'BANK-BESOK',
            'waktu_mulai' => today()->addDay()->setTime(8, 0),
            'waktu_selesai' => today()->addDay()->setTime(9, 0),
        ]);
        $this->createParticipant($tomorrow);

        $pastMapel = MataPelajaran::query()->create([
            'kode_mapel' => 'IPA-EX',
            'nama_mapel' => 'IPA Selesai',
        ]);
        $pastBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-SELESAI',
            'mapel_id' => $pastMapel->id,
            'guru_id' => $this->bank->guru_id,
            'status_aktif' => true,
        ]);
        $pastSchedule = $this->createSchedule([
            'bank_soal_id' => $pastBank->id,
            'waktu_mulai' => today()->subDay()->setTime(8, 0),
            'waktu_selesai' => today()->subDay()->setTime(9, 0),
        ]);
        $this->createParticipant($pastSchedule, [
            'mulai_pada' => today()->subDay()->setTime(8, 5),
            'selesai_pada' => today()->subDay()->setTime(8, 30),
            'status' => 'Selesai',
        ]);
        TokenUjian::query()->create([
            'kode_token' => 'YPM-ABCD',
            'berlaku_sampai' => now()->addMinutes(10),
        ]);

        $this->actingAs($this->siswa)
            ->get(route('portal.student-exams.index'))
            ->assertOk()
            ->assertSee('Matematika Ujian')
            ->assertSee('IPA Selesai')
            ->assertDontSee('BANK-BESOK')
            ->assertDontSee('YPM-ABCD');
    }

    public function test_student_must_enter_global_token_and_start_creates_stable_safe_exam_session(): void
    {
        $attempt = $this->createParticipant($this->jadwal);
        $this->jadwal->update(['pakai_token' => true]);
        PengaturanSistem::query()->create(['durasi_token_menit' => 15]);
        $this->actingAs($this->siswa);

        $this->from(route('portal.student-exams.index'))
            ->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.index'))
            ->assertSessionHasErrors('token');

        $this->from(route('portal.student-exams.index'))
            ->post(route('portal.student-exams.start', $this->jadwal), ['token' => 'YPM-0000'])
            ->assertRedirect(route('portal.student-exams.index'))
            ->assertSessionHasErrors('token');
        $this->assertNull($attempt->fresh()->mulai_pada);

        $token = TokenUjian::query()->create(['kode_token' => 'YPM-ABCD', 'berlaku_sampai' => now()->addMinutes(15)]);
        $this->post(route('portal.student-exams.start', $this->jadwal), ['token' => 'ypm abcd'])
            ->assertRedirect(route('portal.student-exams.show', $attempt));
        $this->assertSame('YPMABCD', $token->fresh()->kode_token);

        $attempt->refresh();
        $this->assertNotNull($attempt->mulai_pada);
        $this->assertCount(6, $attempt->soal_terpilih_json);
        $this->assertSame($this->bank->komposisi_json, $attempt->komposisi_nilai_json);
        $response = $this->get(route('portal.student-exams.show', $attempt))->assertOk()
            ->assertSee('Autosave aktif')
            ->assertSeeInOrder(['id="exam-fullscreen"', 'id="exam-countdown"', 'Navigasi Soal', 'id="exam-question-content"'], false)
            ->assertDontSee('Gunakan tombol Layar Penuh jika tersedia')
            ->assertDontSee('Bobot')
            ->assertSee('id="exam-fullscreen"', false)
            ->assertSee('Soal 1 / 6')
            ->assertSee('Pertanyaan')
            ->assertDontSee('RAHASIA-KUNCI-ISIAN')
            ->assertDontSee('RAHASIA-EMBEDDED')
            ->assertDontSee('RAHASIA-RUBRIK-ESAI');

        $this->assertStringNotContainsString('kunci_jawaban_json', $response->getContent());
        $other = $this->createParticipant($this->jadwal, ['siswa_id' => $this->siswaLain->id]);
        $this->actingAs($this->siswaLain)->post(route('portal.student-exams.start', $this->jadwal), ['token' => 'YPMABCD'])
            ->assertRedirect(route('portal.student-exams.show', $other));
    }

    public function test_exam_cannot_start_before_its_scheduled_window(): void
    {
        $attempt = $this->createParticipant($this->jadwal);
        $this->jadwal->update(['waktu_mulai' => now()->addMinute()]);

        $this->actingAs($this->siswa)
            ->from(route('portal.student-exams.index'))
            ->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.index'))
            ->assertSessionHasErrors('jadwal');

        $this->assertNull($attempt->fresh()->mulai_pada);
    }

    public function test_all_six_question_types_accept_only_valid_answers_and_save_heartbeat(): void
    {
        $attempt = $this->startAttempt();
        $answers = [
            'PG' => 1,
            'PG_KOMPLEKS' => [0],
            'BENAR_SALAH' => [true, false],
            'MENJODOHKAN' => [0, 1],
            'ISIAN_SINGKAT' => 'perangkat lunak',
            'ESAI' => 'Penjelasan siswa untuk pertanyaan esai.',
        ];

        foreach ($this->questions as $type => $question) {
            $this->postJson(route('portal.student-exams.answer.save', $attempt), [
                'butir_soal_id' => $question->id,
                'jawaban' => $answers[$type],
                'is_ragu' => $type === 'ESAI',
            ])->assertOk()->assertJson(['status' => 'saved']);
        }

        $this->assertSame(6, $attempt->jawaban()->count());
        $this->assertSame(
            [true, false],
            $attempt->jawaban()->where('butir_soal_id', $this->questions['BENAR_SALAH']->id)->firstOrFail()->jawaban_json,
        );
        $this->assertTrue($attempt->jawaban()->where('butir_soal_id', $this->questions['ESAI']->id)->firstOrFail()->is_ragu);
        $this->assertNotNull($attempt->fresh()->heartbeat_terakhir);

        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 0,
            'is_ragu' => false,
        ])->assertOk()->assertJson(['status' => 'saved']);

        $this->assertSame(6, $attempt->jawaban()->count());
        $this->assertSame(
            0,
            $attempt->jawaban()->where('butir_soal_id', $this->questions['PG']->id)->firstOrFail()->jawaban_json,
        );

        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 999,
            'is_ragu' => false,
        ])->assertUnprocessable();
    }

    public function test_heartbeat_updates_activity_without_saving_an_answer(): void
    {
        $attempt = $this->startAttempt();
        $lastHeartbeat = $attempt->fresh()->heartbeat_terakhir;
        $this->travel(1)->minutes();

        $this->actingAs($this->siswa)
            ->postJson(route('portal.student-exams.heartbeat', $attempt))
            ->assertOk()
            ->assertJson(['status' => 'active']);

        $this->assertTrue($attempt->fresh()->heartbeat_terakhir->gt($lastHeartbeat));
        $this->assertSame(0, $attempt->jawaban()->count());

        $this->actingAs($this->siswaLain)
            ->postJson(route('portal.student-exams.heartbeat', $attempt))
            ->assertNotFound();
    }

    public function test_exam_room_lists_open_and_upcoming_exams_before_completed_exams(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(9));

        $makeAttempt = function ($start, $end, array $attributes = []) {
            $schedule = $this->jadwal->replicate()->fill([
                'waktu_mulai' => $start,
                'waktu_selesai' => $end,
            ]);
            $schedule->save();

            return $this->createParticipant($schedule, $attributes);
        };

        $later = $makeAttempt(now()->addHours(3), now()->addHours(4));
        $missed = $makeAttempt(now()->subHours(2), now()->subHour());
        $open = $makeAttempt(now()->subMinutes(10), now()->addMinutes(50));
        $next = $makeAttempt(now()->addHour(), now()->addHours(2));
        $completed = $makeAttempt(now()->subHour(), now()->addMinutes(15), [
            'status' => 'Selesai',
            'mulai_pada' => now()->subHour(),
            'selesai_pada' => now()->subMinutes(5),
        ]);

        $attempts = $this->actingAs($this->siswa)
            ->get(route('portal.student-exams.index'))
            ->assertOk()
            ->viewData('attempts');

        $this->assertSame([$open->id, $next->id, $later->id, $missed->id, $completed->id], $attempts->modelKeys());
    }

    public function test_empty_question_composition_falls_back_to_all_bank_questions(): void
    {
        $this->bank->update(['komposisi_json' => []]);
        $draft = $this->bank->butirSoal()->create([
            'tipe_soal' => 'PG',
            'pertanyaan_html' => 'Draf tidak lengkap.',
            'is_draft' => true,
        ]);
        $attempt = $this->createParticipant($this->jadwal);
        $this->actingAs($this->siswa)
            ->get(route('portal.student-exams.index'))
            ->assertOk()
            ->assertSee('data-start-fullscreen', false)
            ->assertSee('await shell.requestFullscreen()', false)
            ->assertSee('name="cbt-exam-fullscreen"', false)
            ->assertSee('6 soal');

        $this->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.show', $attempt));

        $this->assertCount(6, $attempt->fresh()->soal_terpilih_json);
        $this->assertNotContains($draft->id, $attempt->fresh()->soal_terpilih_json);
    }

    public function test_unanswered_favorite_question_can_be_reopened_without_an_error(): void
    {
        $attempt = $this->startAttempt();
        $question = $this->questions['PG'];
        $number = array_search($question->id, $attempt->soal_terpilih_json, true) + 1;
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $question->id, 'jawaban' => null, 'is_ragu' => true,
        ])->assertOk();

        $response = $this->get(route('portal.student-exams.show', [$attempt, 'soal' => $number]))
            ->assertOk()
            ->assertSee('id="is-ragu" type="checkbox" checked', false)
            ->assertSee('#portal-sidebar, #portal-header, #portal-backdrop { display: none !important; }', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertCount(0, (new \DOMXPath($document))->query('//input[@type="radio" and @name="jawaban" and @checked]'));
    }

    public function test_focus_loss_locks_only_after_configured_grace_period(): void
    {
        $attempt = $this->startAttempt();
        PengaturanSistem::query()->create(['batas_fokus_detik' => 10]);
        $this->actingAs($this->siswa);

        $this->postJson(route('portal.student-exams.focus.start', $attempt))
            ->assertOk()->assertJson(['seconds' => 10]);
        $this->travel(6)->seconds();
        $this->postJson(route('portal.student-exams.focus.check', $attempt), ['reason' => 'return'])
            ->assertOk()->assertJson(['status' => 'active']);
        $this->assertNull($attempt->fresh()->fokus_hilang_pada);

        $this->postJson(route('portal.student-exams.focus.start', $attempt))->assertOk();
        $this->travel(11)->seconds();
        $this->postJson(route('portal.student-exams.focus.check', $attempt), ['reason' => 'timer'])
            ->assertStatus(423)->assertJson(['status' => 'locked']);
        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'status' => 'Terkunci',
            'jumlah_pelanggaran' => 1,
            'fokus_hilang_pada' => null,
        ]);
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'Mengunci sesi ujian peserta '.$this->siswa->nama.' karena focus-loss',
            'tipe' => 'danger',
        ]);
    }

    public function test_late_return_and_autosave_do_not_lock_a_student_after_brief_visibility_change(): void
    {
        $attempt = $this->startAttempt();
        $this->actingAs($this->siswa);
        $this->postJson(route('portal.student-exams.focus.start', $attempt))->assertOk();
        $this->travel(12)->seconds();

        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 0,
            'is_ragu' => false,
        ])->assertOk();
        $this->postJson(route('portal.student-exams.focus.check', $attempt), ['reason' => 'return', 'hidden_ms' => 1500])
            ->assertOk()->assertJson(['status' => 'active']);
        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'status' => 'Mengerjakan',
            'jumlah_pelanggaran' => 0,
            'fokus_hilang_pada' => null,
        ]);
    }

    public function test_submission_is_blocked_until_minimum_time_then_finishes_attempt(): void
    {
        $this->jadwal->update(['minimal_selesai_menit' => 5]);
        $attempt = $this->startAttempt();
        $this->actingAs($this->siswa);

        $this->postJson(route('portal.student-exams.submit', $attempt))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ujian');
        $this->assertSame('Mengerjakan', $attempt->fresh()->status);

        $this->travel(6)->minutes();
        $this->postJson(route('portal.student-exams.submit', $attempt))
            ->assertOk()
            ->assertJson(['status' => 'finished']);
        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'status' => 'Selesai',
        ]);
    }

    public function test_submission_scores_saved_answers_and_creates_rows_for_unanswered_questions(): void
    {
        $attempt = $this->startAttempt();
        $this->actingAs($this->siswa);
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 1,
            'is_ragu' => true,
        ])->assertOk();
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG_KOMPLEKS']->id,
            'jawaban' => [0],
            'is_ragu' => false,
        ])->assertOk();

        $number = array_search($this->questions['PG']->id, $attempt->soal_terpilih_json, true) + 1;
        $this->postJson(route('portal.student-exams.submit', $attempt))
            ->assertUnprocessable()->assertJsonValidationErrors('ragu')
            ->assertJsonPath('errors.ragu.0', "Hilangkan tanda ragu-ragu pada soal nomor {$number} sebelum mengumpulkan ujian.");
        $this->assertSame('Mengerjakan', $attempt->fresh()->status);
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 1,
            'is_ragu' => false,
        ])->assertOk();
        $this->postJson(route('portal.student-exams.submit', $attempt))
            ->assertOk()
            ->assertJson(['status' => 'finished']);

        $answers = $attempt->fresh()->jawaban()->get()->keyBy('butir_soal_id');
        $this->assertCount(6, $answers);
        $this->assertSame(1, $answers->get($this->questions['PG']->id)->jawaban_json);
        $this->assertFalse($answers->get($this->questions['PG']->id)->is_ragu);
        $this->assertTrue($answers->get($this->questions['PG']->id)->is_benar);
        $this->assertSame([], $answers->get($this->questions['ESAI']->id)->jawaban_json);
        $this->assertNull($answers->get($this->questions['ESAI']->id)->is_benar);
    }

    public function test_deadline_automatically_finishes_attempt_and_rejects_late_autosave(): void
    {
        $attempt = $this->startAttempt();
        $this->actingAs($this->siswa);
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 1,
            'is_ragu' => true,
        ])->assertOk();
        $this->travel(61)->minutes();

        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 1,
            'is_ragu' => false,
        ])->assertStatus(409)->assertJson(['status' => 'finished']);

        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $attempt->id,
            'status' => 'Selesai',
        ]);
    }

    public function test_student_cannot_read_or_mutate_another_students_attempt(): void
    {
        $attempt = $this->createParticipant($this->jadwal, ['siswa_id' => $this->siswaLain->id, 'mulai_pada' => now()]);

        $this->actingAs($this->siswa)
            ->get(route('portal.student-exams.show', $attempt))
            ->assertNotFound();
        $this->postJson(route('portal.student-exams.answer.save', $attempt), [
            'butir_soal_id' => $this->questions['PG']->id,
            'jawaban' => 1,
            'is_ragu' => false,
        ])->assertNotFound();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function startAttempt(): UjianPeserta
    {
        $attempt = $this->createParticipant($this->jadwal);
        $this->actingAs($this->siswa);
        $this->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.show', $attempt));

        return $attempt->fresh();
    }

    public function test_missing_question_media_blocks_start_until_the_file_is_available(): void
    {
        $disk = Storage::fake('public');
        $question = $this->questions['PG'];
        $question->update(['media_json' => ['soal' => ['diagram.png'], 'opsi' => []]]);
        $attempt = $this->createParticipant($this->jadwal);
        $this->actingAs($this->siswa)->post(route('portal.student-exams.start', $this->jadwal))
            ->assertSessionHasErrors('jadwal');
        $this->assertNull($attempt->fresh()->mulai_pada);
        $path = BankSoalMedia::directory($question->bank_soal_id).'/'.hash('sha256', 'diagram.png').'.png';
        $disk->put($path, 'media test');

        $this->post(route('portal.student-exams.start', $this->jadwal))
            ->assertRedirect(route('portal.student-exams.show', $attempt));
        $this->get(route('portal.student-exams.show', [$attempt, 'nomor' => 1]))->assertOk();
        $data = app(UjianSiswaService::class)->publicQuestion($question, $this->jadwal, $attempt->id);
        $this->assertStringEndsWith('/storage/'.$path, $data['media'][0]['url']);
    }

    private function createParticipant(JadwalUjian $schedule, array $overrides = []): UjianPeserta
    {
        return UjianPeserta::query()->create(array_replace([
            'jadwal_id' => $schedule->id,
            'siswa_id' => $this->siswa->id,
        ], $overrides));
    }

    private function createSchedule(array $overrides = []): JadwalUjian
    {
        $bankSoalId = $overrides['bank_soal_id'] ?? $this->bank->id;

        return JadwalUjian::query()->create(array_replace([
            'bank_soal_id' => $bankSoalId,
            'jenis_ujian_id' => $this->jenis->id,
            'sesi_id' => $this->sesi->id,
            'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => now()->addHour(),
            'minimal_selesai_menit' => 0,
            'kkm' => 75,
            'acak_soal' => true,
            'acak_opsi' => true,
            'pakai_token' => false,
            'status_aktif' => true,
        ], $overrides));
    }

    private function createQuestions(): void
    {
        $fixtures = [
            'PG' => [
                'opsi_json' => ['options' => [['teks' => 'Pilihan A'], ['teks' => 'Pilihan B']]],
                'kunci_jawaban_json' => 1,
            ],
            'PG_KOMPLEKS' => [
                'opsi_json' => ['options' => [['teks' => 'Kompleks A'], ['teks' => 'Kompleks B']]],
                'kunci_jawaban_json' => [0],
            ],
            'BENAR_SALAH' => [
                'opsi_json' => ['statements' => [
                    ['teks' => 'Pernyataan satu', 'jawaban' => 'RAHASIA-EMBEDDED'],
                    ['teks' => 'Pernyataan dua'],
                ]],
                'kunci_jawaban_json' => [true, false],
            ],
            'MENJODOHKAN' => [
                'opsi_json' => ['kiri' => ['CPU', 'RAM'], 'kanan' => ['Prosesor', 'Memori']],
                'kunci_jawaban_json' => [0, 1],
            ],
            'ISIAN_SINGKAT' => [
                'opsi_json' => null,
                'kunci_jawaban_json' => ['jawaban' => 'RAHASIA-KUNCI-ISIAN'],
            ],
            'ESAI' => [
                'opsi_json' => null,
                'kunci_jawaban_json' => null,
                'rubrik_esai' => 'RAHASIA-RUBRIK-ESAI',
            ],
        ];

        foreach ($fixtures as $type => $attributes) {
            $this->questions[$type] = ButirSoal::query()->create(array_merge([
                'bank_soal_id' => $this->bank->id,
                'tipe_soal' => $type,
                'pertanyaan_html' => '<p>Pertanyaan '.$type.'</p>',
                'bobot_poin' => 1,
            ], $attributes));
        }
    }

    private function composition(): array
    {
        $composition = [];
        foreach ([
            'PG' => 40,
            'PG_KOMPLEKS' => 15,
            'BENAR_SALAH' => 15,
            'MENJODOHKAN' => 10,
            'ISIAN_SINGKAT' => 10,
            'ESAI' => 10,
        ] as $type => $weight) {
            $composition[$type] = ['created' => 1, 'shown' => 1, 'weight' => $weight];
        }

        return $composition;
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
