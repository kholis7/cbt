<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\JadwalUjian;
use App\Models\JawabanPeserta;
use App\Models\JenisUjian;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ButirSoalManagementTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Pengguna $guru;

    private Pengguna $guruLain;

    private BankSoal $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = $this->createPengguna('admin', 'admin-butir-soal');
        $this->guru = $this->createPengguna('guru', 'guru-butir-soal');
        $this->guruLain = $this->createPengguna('guru', 'guru-butir-soal-lain');
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MAP-BUTIR',
            'nama_mapel' => 'Bahasa Indonesia',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-BUTIR',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guru->id,
            'opsi_pg' => 4,
        ]);
    }

    public function test_teacher_can_save_incomplete_draft_and_complete_it_from_number_navigation(): void
    {
        $this->actingAs($this->guru);
        $url = route('portal.question-banks.questions.store', $this->bank->id);
        $draftData = ['tipe_soal' => 'PG', 'pertanyaan_html' => '<p>Soal draf untuk dilengkapi.</p>', 'opsi' => ['Satu']];
        $this->post($url, $draftData + ['simpan_draf' => 1])->assertSessionHasNoErrors();
        $draft = $this->bank->butirSoal()->firstOrFail();
        $this->assertTrue($draft->is_draft);
        $this->assertNull($draft->kunci_jawaban_json);
        $edit = route('portal.question-banks.questions.edit', [$this->bank->id, $draft->id]);
        $this->get($edit)->assertOk()->assertSee('Soal draf untuk dilengkapi.')->assertSee('Soal 1, sedang dibuka, Draf');
        $create = route('portal.question-banks.questions.create', $this->bank->id);
        $this->get($create)->assertOk()->assertSee('Soal 1, Draf')->assertSee('Soal baru 2');
        $this->get(route('portal.question-banks.questions.index', ['bankSoal' => $this->bank->id, 'cetak' => 1]))
            ->assertOk()->assertDontSee('Soal draf untuk dilengkapi.');
        $update = route('portal.question-banks.questions.update', [$this->bank->id, $draft->id]);
        $this->put($update, $draftData)->assertSessionHasErrors(['kunci_opsi', 'opsi']);
        $this->put($update, array_replace($draftData, ['opsi' => ['Satu', 'Dua', 'Tiga', 'Empat'], 'kunci_opsi' => 0, 'lanjut_edit' => 1]))
            ->assertRedirect($edit)->assertSessionHasNoErrors();
        $this->assertFalse($draft->refresh()->is_draft);
        $this->get($create)->assertOk()->assertSee('Soal 1, Valid');
    }

    public function test_print_preview_contains_all_questions_and_no_answer_keys(): void
    {
        foreach (range(1, 16) as $number) {
            $this->bank->butirSoal()->create([
                'tipe_soal' => 'ISIAN_SINGKAT',
                'pertanyaan_html' => "Pertanyaan cetak nomor {$number}.",
                'kunci_jawaban_json' => ['jawaban' => 'Kunci yang harus disembunyikan'],
                'bobot_poin' => 1,
            ]);
        }
        $this->actingAs($this->guru)
            ->get(route('portal.question-banks.questions.index', $this->bank->id))
            ->assertOk()->assertSee('Cetak tanpa Jawaban')->assertSee('Cetak dengan Jawaban')->assertDontSee('Pertanyaan cetak nomor 16.');
        $this->get(route('portal.question-banks.questions.index', ['bankSoal' => $this->bank->id, 'cetak' => 1, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('Naskah Soal Ujian')
            ->assertSee('Nama Ujian')
            ->assertSee('Pertanyaan cetak nomor 1.')
            ->assertSee('Pertanyaan cetak nomor 16.')
            ->assertDontSee('Kunci yang harus disembunyikan');
        $this->get(route('portal.question-banks.questions.index', ['bankSoal' => $this->bank->id, 'cetak' => 1, 'jawaban' => 1]))
            ->assertOk()
            ->assertSee('Versi Guru dengan Kunci Jawaban')
            ->assertSee('Kunci yang harus disembunyikan')
            ->assertSee('window.print()', false);
    }

    public function test_teacher_can_create_all_six_types_and_preview_without_answer_keys(): void
    {
        $this->actingAs($this->guru);
        $this->get(route('portal.question-banks.questions.create', $this->bank->id))
            ->assertOk()
            ->assertSee('Tambah Butir Soal')
            ->assertSee('Upload Gambar Soal')
            ->assertSee('Pratinjau gambar opsi A')
            ->assertDontSee('Bobot Poin')
            ->assertSee('PG Kompleks');

        $cases = [
            'PG' => [
                'opsi' => ['Opsi A', 'Opsi B', 'Opsi C', 'Opsi D'],
                'kunci_opsi' => '2',
            ],
            'PG_KOMPLEKS' => [
                'opsi' => ['Opsi A', 'Opsi B', 'Opsi C', 'Opsi D'],
                'kunci_opsi' => ['0', '2'],
            ],
            'BENAR_SALAH' => [
                'pernyataan' => [
                    ['teks' => 'Pernyataan benar'],
                    ['teks' => 'Pernyataan salah'],
                ],
                'kunci_pernyataan' => ['1', '0'],
            ],
            'MENJODOHKAN' => [
                'pasangan' => [
                    ['kiri' => 'CPU', 'kanan' => 'Pemroses'],
                    ['kiri' => 'RAM', 'kanan' => 'Memori sementara'],
                ],
            ],
            'ISIAN_SINGKAT' => [
                'kunci_isian' => 'perangkat lunak',
            ],
            'ESAI' => [
                'rubrik_esai' => 'Nilai berdasarkan ketepatan konsep dan penjelasan.',
            ],
        ];

        foreach ($cases as $type => $fields) {
            $this->post(
                route('portal.question-banks.questions.store', $this->bank->id),
                array_merge($this->questionPayload($type), $fields)
            )->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));
        }

        $this->assertDatabaseCount('butir_soal', 6);
        $pg = ButirSoal::query()->where('tipe_soal', 'PG')->firstOrFail();
        $this->assertSame('1.00', $pg->bobot_poin);
        $this->assertSame(2, $pg->kunci_jawaban_json);
        $this->assertSame('Opsi C', $pg->opsi_json['options'][2]['teks']);

        $complex = ButirSoal::query()->where('tipe_soal', 'PG_KOMPLEKS')->firstOrFail();
        $this->assertSame([0, 2], $complex->kunci_jawaban_json);

        $trueFalse = ButirSoal::query()->where('tipe_soal', 'BENAR_SALAH')->firstOrFail();
        $this->assertSame([true, false], $trueFalse->kunci_jawaban_json);

        $matching = ButirSoal::query()->where('tipe_soal', 'MENJODOHKAN')->firstOrFail();
        $this->assertSame(['CPU', 'RAM'], $matching->opsi_json['kiri']);
        $this->assertSame([0, 1], $matching->kunci_jawaban_json);

        $shortAnswer = ButirSoal::query()->where('tipe_soal', 'ISIAN_SINGKAT')->firstOrFail();
        $this->assertSame('perangkat lunak', $shortAnswer->kunci_jawaban_json['jawaban']);

        $essay = ButirSoal::query()->where('tipe_soal', 'ESAI')->firstOrFail();
        $this->assertSame('Nilai berdasarkan ketepatan konsep dan penjelasan.', $essay->rubrik_esai);

        $this->get(route('portal.question-banks.questions.index', $this->bank->id))
            ->assertOk()
            ->assertSee('Tambah Soal')
            ->assertDontSee('Impor dari Excel 2010')
            ->assertSee('Satuan Pendidikan')
            ->assertSeeInOrder(['A. Soal Pilihan Ganda', 'B. Soal Pilihan Ganda Kompleks', 'C. Soal Benar / Salah', 'D. Soal Menjodohkan', 'E. Soal Isian Singkat', 'F. Soal Esai / Uraian'])
            ->assertDontSee('Kunci jawaban')
            ->assertDontSee('Rubrik penilaian')
            ->assertDontSee('Nilai berdasarkan ketepatan konsep dan penjelasan.');
    }

    public function test_rich_text_is_sanitized_and_empty_prompt_is_rejected(): void
    {
        $this->actingAs($this->guru);
        $payload = array_merge($this->questionPayload('PG'), [
            'pertanyaan_html' => '<p onclick="alert(1)">Aman <strong>tebal</strong><script>alert(2)</script></p>',
            'opsi' => ['A', 'B', 'C', 'D'],
            'kunci_opsi' => '0',
        ]);

        $this->post(route('portal.question-banks.questions.store', $this->bank->id), $payload)
            ->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $saved = ButirSoal::query()->firstOrFail();
        $this->assertStringContainsString('<strong>tebal</strong>', $saved->pertanyaan_html);
        $this->assertStringNotContainsString('onclick', $saved->pertanyaan_html);
        $this->assertStringNotContainsString('<script', $saved->pertanyaan_html);

        $payload['pertanyaan_html'] = '<p><script>alert(1)</script></p>';
        $this->from(route('portal.question-banks.questions.create', $this->bank->id))
            ->post(route('portal.question-banks.questions.store', $this->bank->id), $payload)
            ->assertSessionHasErrors('pertanyaan_html');

        $this->assertDatabaseCount('butir_soal', 1);
    }

    public function test_manual_code_block_is_saved_and_rendered_as_literal_text(): void
    {
        $this->actingAs($this->guru);
        $code = '<?php echo 1 < 2; ?>';
        $payload = array_merge($this->questionPayload('ESAI'), [
            'pertanyaan_html' => '<pre><code>'.e($code).'</code></pre>',
            'rubrik_esai' => 'Nilai ketepatan sintaks.',
        ]);

        $this->post(route('portal.question-banks.questions.store', $this->bank->id), $payload)
            ->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $saved = ButirSoal::query()->firstOrFail();
        $this->assertSame($code, $this->textFromHtml($saved->pertanyaan_html));
        $this->assertStringContainsString('<pre><code>', $saved->pertanyaan_html);
        $this->assertStringNotContainsString('<script', $saved->pertanyaan_html);

        $this->get(route('portal.question-banks.questions.index', $this->bank->id))
            ->assertOk()
            ->assertSee('&lt;?php echo 1 &lt; 2; ?&gt;', false);
    }

    public function test_question_and_option_images_are_saved_replaced_and_removed_safely(): void
    {
        Storage::fake('public');
        $this->actingAs($this->guru);
        $payload = array_merge($this->questionPayload('PG'), [
            'pertanyaan_html' => '<p>Pertanyaan bergambar</p>',
            'gambar_soal' => UploadedFile::fake()->image('soal.jpg'),
            'opsi' => ['Opsi A', 'Opsi B', 'Opsi C', 'Opsi D'],
            'gambar_opsi' => [0 => UploadedFile::fake()->image('opsi-a.png')],
            'kunci_opsi' => '0',
        ]);

        $this->post(route('portal.question-banks.questions.store', $this->bank->id), $payload)
            ->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $question = ButirSoal::query()->firstOrFail();
        $oldQuestionImage = $question->gambar_soal_path;
        $oldOptionImage = $question->opsi_json['options'][0]['gambar_path'];
        Storage::disk('public')->assertExists($oldQuestionImage);
        Storage::disk('public')->assertExists($oldOptionImage);

        $this->get(route('portal.question-banks.questions.edit', [$this->bank->id, $question->id]))
            ->assertOk()
            ->assertSee('Edit Butir Soal')
            ->assertSee('Gambar soal saat ini');

        $this->put(route('portal.question-banks.questions.update', [$this->bank->id, $question->id]), array_merge(
            $this->questionPayload('PG'),
            [
                'gambar_soal' => UploadedFile::fake()->image('soal-baru.png'),
                'gambar_opsi' => [0 => UploadedFile::fake()->image('opsi-a-baru.png')],
                'opsi' => ['', 'Opsi B', 'Opsi C', 'Opsi D'],
                'kunci_opsi' => '0',
            ]
        ))->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $question->refresh();
        $newQuestionImage = $question->gambar_soal_path;
        $newOptionImage = $question->opsi_json['options'][0]['gambar_path'];
        $this->assertNotSame($oldQuestionImage, $newQuestionImage);
        $this->assertNotSame($oldOptionImage, $newOptionImage);
        Storage::disk('public')->assertMissing($oldQuestionImage);
        Storage::disk('public')->assertMissing($oldOptionImage);
        Storage::disk('public')->assertExists($newQuestionImage);
        Storage::disk('public')->assertExists($newOptionImage);

        $this->put(route('portal.question-banks.questions.update', [$this->bank->id, $question->id]), array_merge(
            $this->questionPayload('PG'),
            [
                'opsi' => ['Opsi A', 'Opsi B', 'Opsi C', 'Opsi D'],
                'kunci_opsi' => '0',
                'hapus_gambar_soal' => '1',
                'hapus_gambar_opsi' => [0 => '1'],
            ]
        ))->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $question->refresh();
        $this->assertNull($question->gambar_soal_path);
        $this->assertNull($question->opsi_json['options'][0]['gambar_path']);
        Storage::disk('public')->assertMissing($newQuestionImage);
        Storage::disk('public')->assertMissing($newOptionImage);
    }

    public function test_new_question_images_are_removed_when_the_database_transaction_fails(): void
    {
        Storage::fake('public');
        LogAktivitas::creating(function () {
            throw new RuntimeException('Simulated activity-log failure.');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($this->guru)
                ->post(route('portal.question-banks.questions.store', $this->bank->id), array_merge(
                    $this->questionPayload('PG'),
                    [
                        'gambar_soal' => UploadedFile::fake()->image('soal-gagal.jpg'),
                        'opsi' => ['Opsi A', 'Opsi B', 'Opsi C', 'Opsi D'],
                        'gambar_opsi' => [0 => UploadedFile::fake()->image('opsi-gagal.png')],
                        'kunci_opsi' => '0',
                    ]
                ));

            $this->fail('The simulated activity-log failure should be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated activity-log failure.', $exception->getMessage());
        }

        $this->assertDatabaseCount('butir_soal', 0);
        $this->assertSame([], Storage::disk('public')->allFiles("bank-soal/{$this->bank->id}/questions"));
    }

    public function test_teacher_cannot_view_or_change_another_teachers_questions(): void
    {
        $otherBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-GURU-LAIN',
            'mapel_id' => $this->bank->mapel_id,
            'guru_id' => $this->guruLain->id,
            'opsi_pg' => 4,
        ]);
        $question = $otherBank->butirSoal()->create([
            'tipe_soal' => 'ESAI',
            'pertanyaan_html' => '<p>Soal pribadi.</p>',
            'rubrik_esai' => 'Rubrik.',
        ]);

        $this->actingAs($this->guru)
            ->get(route('portal.question-banks.questions.index', $otherBank->id))
            ->assertNotFound();

        $this->get(route('portal.question-banks.questions.edit', [$otherBank->id, $question->id]))
            ->assertNotFound();

        $this->delete(route('portal.question-banks.questions.destroy', [$otherBank->id, $question->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('butir_soal', ['id' => $question->id]);
    }

    public function test_admin_can_manage_questions_in_another_teachers_bank(): void
    {
        $otherBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-ADMIN-LAIN',
            'mapel_id' => $this->bank->mapel_id,
            'guru_id' => $this->guruLain->id,
            'opsi_pg' => 4,
        ]);
        $question = $otherBank->butirSoal()->create([
            'tipe_soal' => 'ESAI',
            'pertanyaan_html' => '<p>Soal lintas guru.</p>',
            'rubrik_esai' => 'Rubrik awal.',
        ]);

        $this->actingAs($this->admin)
            ->get(route('portal.question-banks.questions.index', $otherBank->id))
            ->assertOk()
            ->assertSee('Soal lintas guru.');

        $this->put(route('portal.question-banks.questions.update', [$otherBank->id, $question->id]), array_merge(
            $this->questionPayload('ESAI'),
            ['rubrik_esai' => 'Rubrik diperbarui.']
        ))->assertRedirect(route('portal.question-banks.questions.index', $otherBank->id));

        $this->assertDatabaseHas('butir_soal', [
            'id' => $question->id,
            'rubrik_esai' => 'Rubrik diperbarui.',
        ]);
    }

    public function test_question_import_template_and_valid_xlsx_import(): void
    {
        $this->actingAs($this->guru);

        $this->get(route('portal.question-banks.questions.template', $this->bank->id))
            ->assertOk()
            ->assertDownload('template-soal-'.$this->bank->kode_bank.'.xlsx');

        $file = $this->makeWorkbook([
            ['Tipe', 'Pertanyaan', 'Opsi', 'Jawaban', 'Poin', 'Rubrik'],
            ['PG', 'Protokol web aman?', 'HTTP|HTTPS|FTP|SSH', '1', 2, ''],
            ['PG_KOMPLEKS', 'Pilih protokol web.', 'HTTP|HTTPS|FTP|SSH', '0|1', 2, ''],
            ['BENAR_SALAH', 'Periksa pernyataan.', 'TCP andal|UDP andal', '1|0', 2, ''],
            ['MENJODOHKAN', 'Pasangkan perangkat.', 'CPU=>Pemroses|RAM=>Memori', '', 2, ''],
            ['ISIAN_SINGKAT', 'Apa kepanjangan LAN?', '', 'Local Area Network', 1, ''],
            ['ESAI', 'Jelaskan jaringan komputer.', '', '', 5, 'Ketepatan konsep'],
        ]);

        $this->post(route('portal.question-banks.questions.import', $this->bank->id), ['file' => $file])
            ->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id))
            ->assertSessionHas('status', 'Impor selesai: 6 soal baru, 0 diperbarui, 0 dilewati, 0 media baru.');

        $this->assertDatabaseCount('butir_soal', 6);
        $pg = ButirSoal::query()->where('tipe_soal', 'PG')->firstOrFail();
        $this->assertSame(1, $pg->kunci_jawaban_json);
        $this->assertSame('HTTPS', $pg->opsi_json['options'][1]['teks']);
        $essay = ButirSoal::query()->where('tipe_soal', 'ESAI')->firstOrFail();
        $this->assertSame('Jelaskan jaringan komputer.', $this->textFromHtml($essay->pertanyaan_html));
        $this->assertSame([true, false], ButirSoal::query()->where('tipe_soal', 'BENAR_SALAH')->firstOrFail()->kunci_jawaban_json);
        $this->assertSame(['CPU', 'RAM'], ButirSoal::query()->where('tipe_soal', 'MENJODOHKAN')->firstOrFail()->opsi_json['kiri']);
    }

    public function test_question_import_rejects_invalid_rows_atomically(): void
    {
        $this->actingAs($this->guru);
        $file = $this->makeWorkbook([
            ['Tipe', 'Pertanyaan', 'Opsi', 'Jawaban', 'Poin', 'Rubrik'],
            ['PG', 'Valid question?', 'A|B|C|D', '0', 1, ''],
            ['PG', 'Invalid answer?', 'A|B|C|D', '7', 1, ''],
        ]);

        $this->from(route('portal.question-banks.questions.index', $this->bank->id))
            ->post(route('portal.question-banks.questions.import', $this->bank->id), ['file' => $file])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('butir_soal', 0);
    }

    public function test_workbook_media_resolves_after_separate_zip_upload(): void
    {
        Storage::fake('public');
        $this->actingAs($this->guru);
        $prefix = ['bankSoal' => $this->bank->id];
        $template = $this->get(route('portal.question-banks.questions.template', $prefix))->assertOk();
        $book = IOFactory::load($template->baseResponse->getFile()->getPathname());
        $this->assertSame(['PG', 'PG Kompleks', 'Benar Salah', 'Menjodohkan', 'Isian Singkat', 'Esai'], $book->getSheetNames());
        $book->getSheetByName('PG')->fromArray([1, null, null, 'Opsi B', 'Opsi C', 'Opsi D', null, 'A', 'Diagram.png', 'diagram-2.png', 'opsi-a.png'], null, 'A2');
        $book->getSheetByName('Esai')->fromArray([2, 'Uraikan jawabannya.', 'Rubrik penilaian.'], null, 'A2');
        $excel = function () use ($book): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'cbt-multisheet-');
            try {
                (new Xlsx($book))->save($path);

                return UploadedFile::fake()->createWithContent('soal.xlsx', file_get_contents($path));
            } finally {
                unlink($path);
            }
        };
        $import = route('portal.question-banks.questions.import', $prefix);
        $this->post($import, ['file' => $excel()])
            ->assertSessionHas('status', 'Impor selesai: 2 soal baru, 0 diperbarui, 0 dilewati, 0 media baru.');
        $originalPg = $this->bank->butirSoal()->where('tipe_soal', 'PG')->firstOrFail();
        $originalPg->update(['nomor_impor' => null]);
        $url = route('portal.question-banks.questions.index', $prefix);
        $this->get($url)->assertOk()->assertSee('Diagram.png — file belum tersedia')->assertSee('opsi-a.png — file belum tersedia');
        $imageFile = UploadedFile::fake()->image('diagram.png');
        $image = file_get_contents($imageFile->getPathname());
        $this->post($import, ['media_zip' => $this->mediaArchive(['diagram.png' => $image])])->assertSessionHasErrors('file');
        $book->getSheetByName('Esai')->setCellValue('B2', 'Soal esai diperbarui.');
        $this->post($import, [
            'file' => $excel(),
            'media_zip' => $this->mediaArchive(['media/../diagram.png' => $image]),
        ])->assertSessionHasErrors('media_zip');
        $this->assertDatabaseMissing('butir_soal', ['pertanyaan_html' => 'Soal esai diperbarui.']);
        $this->post($import, [
            'file' => $excel(),
            'media_zip' => $this->mediaArchive(['media/diagram.png' => $image, 'diagram-2.png' => $image, 'opsi-a.png' => $image]),
        ])->assertRedirect($url)->assertSessionHas('status', 'Impor selesai: 0 soal baru, 1 diperbarui, 1 dilewati, 3 media baru.');
        $this->post($import, ['file' => $excel()])
            ->assertSessionHas('status', 'Impor selesai: 0 soal baru, 0 diperbarui, 2 dilewati, 0 media baru.');
        $this->get($url)->assertOk()->assertSee('alt="Diagram.png"', false)->assertSee('alt="opsi-a.png"', false)
            ->assertDontSee('file belum tersedia');
        foreach ([0, 1] as $withAnswers) {
            $this->get(route('portal.question-banks.questions.index', $prefix + ['cetak' => 1, 'jawaban' => $withAnswers]))
                ->assertOk()
                ->assertSee('alt="Diagram.png" loading="eager"', false)
                ->assertSee('alt="opsi-a.png" loading="eager"', false)
                ->assertSee('await image.decode()', false);
        }
        $this->assertDatabaseCount('butir_soal', 2);
        $this->assertSame(1, (int) $originalPg->fresh()->nomor_impor);
        $this->assertSame(0, $this->bank->butirSoal()->where('tipe_soal', 'PG')->firstOrFail()->kunci_jawaban_json);
    }

    private function mediaArchive(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt-media-');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            foreach ($entries as $name => $bytes) {
                $zip->addFromString($name, $bytes);
            }
            $zip->close();

            return UploadedFile::fake()->createWithContent('media.zip', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_imported_code_and_html_are_saved_and_rendered_as_literal_text(): void
    {
        $this->actingAs($this->guru);
        $prompt = '<script>alert(1)</script> SELECT * FROM users WHERE id < 5';
        $file = $this->makeWorkbook([
            ['Tipe', 'Pertanyaan', 'Opsi', 'Jawaban', 'Poin', 'Rubrik'],
            ['ESAI', $prompt, '', '', 1, 'Jelaskan kode.'],
        ]);

        $this->post(route('portal.question-banks.questions.import', $this->bank->id), ['file' => $file])
            ->assertRedirect(route('portal.question-banks.questions.index', $this->bank->id));

        $saved = ButirSoal::query()->firstOrFail();
        $this->assertSame($prompt, $this->textFromHtml($saved->pertanyaan_html));
        $this->assertStringNotContainsString('<script', $saved->pertanyaan_html);

        $this->get(route('portal.question-banks.questions.index', $this->bank->id))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; SELECT * FROM users WHERE id &lt; 5', false);
    }

    public function test_teacher_cannot_import_questions_to_another_teachers_bank(): void
    {
        $otherBank = BankSoal::query()->create([
            'kode_bank' => 'BANK-IMPORT-GURU-LAIN',
            'mapel_id' => $this->bank->mapel_id,
            'guru_id' => $this->guruLain->id,
            'opsi_pg' => 4,
        ]);

        $this->actingAs($this->guru)
            ->post(route('portal.question-banks.questions.import', $otherBank->id), [])
            ->assertNotFound();
    }

    public function test_owner_can_empty_question_bank_after_confirmation(): void
    {
        Storage::fake('public');
        $path = "bank-soal/{$this->bank->id}/questions/soal.png";
        Storage::disk('public')->put($path, 'gambar');
        $question = $this->bank->butirSoal()->create(['tipe_soal' => 'ESAI', 'pertanyaan_html' => 'Soal', 'gambar_soal_path' => $path]);
        $draft = $this->bank->butirSoal()->create(['tipe_soal' => 'ESAI', 'pertanyaan_html' => 'Draf', 'is_draft' => true]);
        $url = route('portal.question-banks.questions.destroy-all', $this->bank->id);
        $index = route('portal.question-banks.questions.index', $this->bank->id);

        $this->actingAs($this->guruLain)->delete($url, ['konfirmasi' => 1])->assertNotFound();
        $this->actingAs($this->guru)->get($index)->assertOk()->assertSee('Kosongkan Semua Soal (2)');
        $this->from($index)->delete($url)->assertSessionHasErrors('konfirmasi');
        $this->assertModelExists($question);

        $this->delete($url, ['konfirmasi' => 1])->assertRedirect($index)->assertSessionHas('status');
        $this->assertModelMissing($question);
        $this->assertModelMissing($draft);
        $this->assertModelExists($this->bank);
        Storage::disk('public')->assertMissing($path);
        $this->get($index)->assertOk()->assertDontSee('Kosongkan Semua Soal');
    }

    public function test_questions_with_saved_answers_are_protected_from_edit_and_delete(): void
    {
        $question = $this->bank->butirSoal()->create([
            'tipe_soal' => 'ESAI',
            'pertanyaan_html' => '<p>Soal yang sudah dikerjakan.</p>',
            'rubrik_esai' => 'Rubrik awal.',
        ]);
        $siswa = $this->createPengguna('siswa', 'siswa-jawab-butir');
        $jenisUjian = JenisUjian::query()->create([
            'kode' => 'UJIAN-BUTIR',
            'nama' => 'Ujian Butir',
        ]);
        $sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-BUTIR',
            'nama_sesi' => 'Sesi Butir',
        ]);
        $jadwal = JadwalUjian::query()->create([
            'bank_soal_id' => $this->bank->id,
            'jenis_ujian_id' => $jenisUjian->id,
            'sesi_id' => $sesi->id,
            'waktu_mulai' => '2026-12-01 08:00:00',
            'waktu_selesai' => '2026-12-01 09:00:00',
            'lama_menit' => 60,
        ]);
        $ujianPeserta = UjianPeserta::query()->create([
            'jadwal_id' => $jadwal->id,
            'siswa_id' => $siswa->id,
        ]);
        $ujianPeserta->update([
            'status' => 'Selesai',
            'mulai_pada' => now()->subMinute(),
            'selesai_pada' => now(),
            'soal_terpilih_json' => [$question->id],
            'nilai_esai' => 75,
            'nilai_akhir' => 75,
        ]);
        $clearUrl = route('portal.question-banks.questions.destroy-all', $this->bank->id);
        $index = route('portal.question-banks.questions.index', $this->bank->id);
        JawabanPeserta::query()->create([
            'ujian_peserta_id' => $ujianPeserta->id,
            'butir_soal_id' => $question->id,
            'jawaban_json' => ['teks' => 'Jawaban siswa'],
        ]);

        $this->actingAs($this->guru)
            ->from(route('portal.question-banks.questions.index', $this->bank->id))
            ->put(route('portal.question-banks.questions.update', [$this->bank->id, $question->id]), array_merge(
                $this->questionPayload('ESAI'),
                ['rubrik_esai' => 'Rubrik baru.']
            ))
            ->assertSessionHasErrors('butir_soal');

        $this->delete(route('portal.question-banks.questions.destroy', [$this->bank->id, $question->id]))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('butir_soal', [
            'id' => $question->id,
            'rubrik_esai' => 'Rubrik awal.',
        ]);

        $this->delete($clearUrl, ['konfirmasi' => 1])->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertModelMissing($question);
        $this->assertDatabaseMissing('jawaban_peserta', ['ujian_peserta_id' => $ujianPeserta->id]);
        $this->assertDatabaseHas('ujian_peserta', [
            'id' => $ujianPeserta->id,
            'status' => 'Mengerjakan',
            'mulai_pada' => null,
            'selesai_pada' => null,
            'soal_terpilih_json' => null,
            'nilai_esai' => null,
            'nilai_akhir' => null,
        ]);
        $this->assertModelExists($jadwal);
    }

    private function questionPayload(string $type): array
    {
        return [
            'tipe_soal' => $type,
            'pertanyaan_html' => '<p>Pertanyaan tes.</p>',
        ];
    }

    private function makeWorkbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Soal');
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'cbt-soal-import-');

        try {
            (new Xlsx($spreadsheet))->save($path);
            $contents = file_get_contents($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }

        return UploadedFile::fake()->createWithContent('soal.xlsx', $contents);
    }

    private function textFromHtml(string $html): string
    {
        return html_entity_decode(strip_tags($html));
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' Butir',
            'username' => $username,
            'password' => 'kata-sandi-rahasia',
            'level_akses' => $peran === 'admin' ? 'Admin' : ($peran === 'guru' ? 'Guru' : null),
            'nip' => $peran === 'guru' ? 'NIP-'.strtoupper(str_replace('-', '', $username)) : null,
            'no_peserta' => $peran === 'siswa' ? 'PESERTA-'.strtoupper(str_replace('-', '', $username)) : null,
        ]);
    }
}
