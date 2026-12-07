<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\FilePendukung;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BankSoalManagementTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Pengguna $guru;

    private Pengguna $guruLain;

    private MataPelajaran $mapel;

    private Kejuruan $kejuruan;

    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = $this->createPengguna('admin', 'admin-bank-soal');
        $this->guru = $this->createPengguna('guru', 'guru-bank-soal');
        $this->guruLain = $this->createPengguna('guru', 'guru-bank-soal-lain');
        $this->mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MAP-BS',
            'nama_mapel' => 'Matematika',
        ]);
        $level = Level::query()->create(['kode' => 'XI-BS', 'nama' => 'Kelas XI']);
        $this->kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-BS', 'nama' => 'Teknik Komputer']);
        $this->kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-BS',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $this->kejuruan->id,
        ]);
    }

    public function test_bank_list_explains_why_a_bank_is_not_ready_and_matches_dashboard_count(): void
    {
        Storage::fake('public');
        $bank = $this->createBank('BANK-STATUS', $this->guru);
        $bank->update(['status_aktif' => true, 'komposisi_json' => ['PG' => ['shown' => 2]]]);
        $bank->butirSoal()->create([
            'tipe_soal' => 'PG', 'pertanyaan_html' => 'Soal gambar',
            'media_json' => ['soal' => ['diagram.png']],
        ]);
        $bank->butirSoal()->create(['tipe_soal' => 'PG', 'pertanyaan_html' => 'Draf', 'is_draft' => true]);

        $this->actingAs($this->guru)->get(route('portal.home'))->assertOk()->assertViewHas('jumlahBankSoalValid', 0);
        $this->get(route('portal.question-banks.index'))->assertOk()
            ->assertSee('Belum Valid')->assertSee('1 soal valid tersedia')
            ->assertSee('kurangi Jumlah Tampil')->assertSee('Media diagram.png belum tersedia');

        $bank->update(['komposisi_json' => ['PG' => ['shown' => 1]]]);
        Storage::disk('public')->put("bank-soal/{$bank->id}/media/".hash('sha256', 'diagram.png').'.png', 'gambar');
        $this->get(route('portal.question-banks.index'))->assertOk()->assertSee('Siap Ujian')->assertDontSee('Yang perlu diperbaiki');
        $this->get(route('portal.home'))->assertOk()->assertViewHas('jumlahBankSoalValid', 1);

        $this->createBank('BANK-BELUM-SIAP', $this->guru);
        $this->createBank('BANK-GURU-LAIN', $this->guruLain);
        $this->get(route('portal.question-banks.index', ['validitas' => 'belum-valid', 'cari' => 'BANK']))
            ->assertOk()->assertSee('BANK-BELUM-SIAP')->assertDontSee('BANK-STATUS')->assertDontSee('BANK-GURU-LAIN');
        $this->get(route('portal.question-banks.index', ['validitas' => 'valid']))
            ->assertOk()->assertSee('BANK-STATUS')->assertDontSee('BANK-BELUM-SIAP');

        $this->actingAs($this->admin)->get(route('portal.home'))
            ->assertOk()->assertViewHas('jumlahBankSoalBelumValid', 2)->assertSee('BANK SOAL BELUM VALID');
    }

    public function test_admin_can_create_and_search_bank_soal_with_targets_and_composition(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('portal.question-banks.create'))
            ->assertOk()
            ->assertSee('Komposisi Tipe Soal')
            ->assertSee('Teknik Komputer');

        $this->post(route('portal.question-banks.store'), $this->payload([
            'kode_bank' => '  mtk-xi-2026 ',
        ]))->assertRedirect(route('portal.question-banks.index'));

        $bankSoal = BankSoal::query()->where('kode_bank', 'MTK-XI-2026')->firstOrFail();
        $this->assertSame($this->guru->id, $bankSoal->guru_id);
        $this->assertSame($this->mapel->id, $bankSoal->mapel_id);
        $this->assertSame(4, $bankSoal->opsi_pg);
        $this->assertSame(100, array_sum(array_column($bankSoal->komposisi_json, 'weight')));
        $this->assertTrue($bankSoal->kejuruan->contains($this->kejuruan));
        $this->assertTrue($bankSoal->kelas->contains($this->kelas));
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'Membuat bank soal MTK-XI-2026',
            'tipe' => 'success',
        ]);

        $this->get(route('portal.question-banks.index', ['cari' => 'Matematika']))
            ->assertOk()
            ->assertSee('MTK-XI-2026');
    }

    public function test_teacher_can_manage_only_owned_banks_and_cannot_assign_another_owner(): void
    {
        $milikGuru = $this->createBank('BANK-GURU', $this->guru);
        $milikGuruLain = $this->createBank('BANK-GURU-LAIN', $this->guruLain);

        $this->actingAs($this->guru)
            ->get(route('portal.question-banks.index'))
            ->assertOk()
            ->assertSee('BANK-GURU')
            ->assertSee('Tambah Soal')
            ->assertDontSee('BANK-GURU-LAIN');

        $this->get(route('portal.question-banks.questions.index', ['bankSoal' => $milikGuru->id, 'tambah' => 1]))
            ->assertOk()
            ->assertSee('Buat Soal Manual')
            ->assertSee(route('portal.ai-generator.index', ['bank' => $milikGuru->id]))
            ->assertSee('Impor dari Excel 2010');

        $this->get(route('portal.question-banks.edit', $milikGuruLain->id))->assertNotFound();

        $this->put(route('portal.question-banks.update', $milikGuru->id), $this->payload([
            'kode_bank' => 'BANK-GURU-UPDATED',
            'guru_id' => $this->guruLain->id,
        ]))->assertRedirect(route('portal.question-banks.index'));

        $this->assertDatabaseHas('bank_soal', [
            'id' => $milikGuru->id,
            'kode_bank' => 'BANK-GURU-UPDATED',
            'guru_id' => $this->guru->id,
        ]);

        $this->post(route('portal.question-banks.store'), $this->payload([
            'kode_bank' => 'BANK-GURU-BARU',
            'guru_id' => $this->guruLain->id,
            'komposisi' => array_map(fn () => ['created' => 0, 'shown' => 0, 'weight' => 0], $this->payload()['komposisi']),
        ]))->assertRedirect(route('portal.question-banks.index'));

        $this->assertDatabaseHas('bank_soal', [
            'kode_bank' => 'BANK-GURU-BARU',
            'guru_id' => $this->guru->id,
        ]);
    }

    public function test_admin_can_update_owner_and_sync_jurusan_and_kelas(): void
    {
        $bankSoal = $this->createBank('BANK-UPDATE', $this->guru);
        $jurusanBaru = Kejuruan::query()->create(['kode' => 'RPL-BS', 'nama' => 'Rekayasa Perangkat Lunak']);
        $kelasBaru = Kelas::query()->create([
            'kode' => 'XI-RPL-BS',
            'nama' => 'XI RPL 1',
            'level_id' => $this->kelas->level_id,
            'kejuruan_id' => $jurusanBaru->id,
        ]);

        $this->actingAs($this->admin)
            ->put(route('portal.question-banks.update', $bankSoal->id), $this->payload([
                'kode_bank' => 'BANK-UPDATE-V2',
                'guru_id' => $this->guruLain->id,
                'kejuruan_ids' => [$jurusanBaru->id],
                'kelas_ids' => [$kelasBaru->id],
                'opsi_pg' => 5,
            ]))
            ->assertRedirect(route('portal.question-banks.index'));

        $bankSoal->refresh();
        $this->assertSame('BANK-UPDATE-V2', $bankSoal->kode_bank);
        $this->assertSame($this->guruLain->id, $bankSoal->guru_id);
        $this->assertSame(5, $bankSoal->opsi_pg);
        $this->assertSame([$jurusanBaru->id], $bankSoal->kejuruan->modelKeys());
        $this->assertSame([$kelasBaru->id], $bankSoal->kelas->modelKeys());
    }

    public function test_invalid_composition_and_mismatched_target_are_rejected(): void
    {
        $this->actingAs($this->admin);

        $payload = $this->payload(['kode_bank' => 'BANK-BOBOT-SALAH']);
        $payload['komposisi']['ESAI']['weight'] = 1;
        $this->from(route('portal.question-banks.create'))
            ->post(route('portal.question-banks.store'), $payload)
            ->assertSessionHasErrors('komposisi');

        $jurusanLain = Kejuruan::query()->create(['kode' => 'RPL-BS-2', 'nama' => 'Rekayasa Perangkat Lunak']);
        $payload = $this->payload([
            'kode_bank' => 'BANK-TARGET-SALAH',
            'kejuruan_ids' => [$jurusanLain->id],
        ]);
        $this->from(route('portal.question-banks.create'))
            ->post(route('portal.question-banks.store'), $payload)
            ->assertSessionHasErrors('kelas_ids');

        $this->assertDatabaseMissing('bank_soal', ['kode_bank' => 'BANK-BOBOT-SALAH']);
        $this->assertDatabaseMissing('bank_soal', ['kode_bank' => 'BANK-TARGET-SALAH']);
    }

    public function test_admin_cannot_assign_inactive_teacher_or_rename_bank_with_supporting_files(): void
    {
        $inactiveGuru = $this->createPengguna('guru', 'guru-bank-soal-nonaktif');
        $inactiveGuru->update(['status_aktif' => 'Tidak Aktif']);

        $this->actingAs($this->admin)
            ->from(route('portal.question-banks.create'))
            ->post(route('portal.question-banks.store'), $this->payload([
                'kode_bank' => 'BANK-GURU-NONAKTIF',
                'guru_id' => $inactiveGuru->id,
            ]))
            ->assertSessionHasErrors('guru_id');

        $bankSoal = $this->createBank('BANK-ADA-FILE', $this->guru);
        FilePendukung::query()->create([
            'nama_file' => 'materi.pdf',
            'path_file' => 'bank-soal/materi.pdf',
            'tipe_file' => 'application/pdf',
            'ukuran_kb' => 80,
            'kode_bank' => $bankSoal->kode_bank,
        ]);

        $this->from(route('portal.question-banks.edit', $bankSoal->id))
            ->put(route('portal.question-banks.update', $bankSoal->id), $this->payload([
                'kode_bank' => 'BANK-KODE-BARU',
            ]))
            ->assertSessionHasErrors('kode_bank');

        $this->assertDatabaseHas('bank_soal', [
            'id' => $bankSoal->id,
            'kode_bank' => 'BANK-ADA-FILE',
        ]);
    }

    public function test_bank_with_questions_cannot_be_deleted_but_unused_bank_can(): void
    {
        $withQuestion = $this->createBank('BANK-ADA-SOAL', $this->guru);
        ButirSoal::query()->create([
            'bank_soal_id' => $withQuestion->id,
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Soal tes.</p>',
        ]);
        $unused = $this->createBank('BANK-KOSONG', $this->guru);

        $this->actingAs($this->guru)
            ->from(route('portal.question-banks.index'))
            ->delete(route('portal.question-banks.destroy', $withQuestion->id))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('bank_soal', ['id' => $withQuestion->id]);

        $this->delete(route('portal.question-banks.destroy', $unused->id))
            ->assertRedirect(route('portal.question-banks.index'));

        $this->assertDatabaseMissing('bank_soal', ['id' => $unused->id]);
        $this->assertDatabaseMissing('bank_soal_kelas', ['bank_soal_id' => $unused->id]);
        $this->assertDatabaseMissing('bank_soal_kejuruan', ['bank_soal_id' => $unused->id]);
    }

    public function test_admin_can_copy_bank_questions_and_supporting_files_to_another_teacher(): void
    {
        Storage::fake('public');
        $source = $this->createBank('BANK-SUMBER', $this->guru);
        $questionImage = 'bank-soal/'.$source->id.'/questions/pertanyaan.jpg';
        $optionImage = 'bank-soal/'.$source->id.'/questions/opsi.jpg';
        $supportingPath = 'bank-soal/'.$source->id.'/supporting/materi.pdf';
        Storage::disk('public')->put($questionImage, 'question image');
        Storage::disk('public')->put($optionImage, 'option image');
        Storage::disk('public')->put($supportingPath, 'supporting document');
        $source->butirSoal()->create([
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Soal sumber.</p>',
            'gambar_soal_path' => $questionImage,
            'opsi_json' => ['options' => [
                ['teks' => 'A', 'gambar_path' => $optionImage],
                ['teks' => 'B', 'gambar_path' => null],
                ['teks' => 'C', 'gambar_path' => null],
                ['teks' => 'D', 'gambar_path' => null],
            ]],
            'kunci_jawaban_json' => 1,
            'bobot_poin' => 3,
        ]);
        FilePendukung::query()->create([
            'nama_file' => 'materi.pdf',
            'path_file' => $supportingPath,
            'tipe_file' => 'application/pdf',
            'ukuran_kb' => 100,
            'kode_bank' => $source->kode_bank,
        ]);

        $this->actingAs($this->admin)
            ->post(route('portal.question-banks.copy', $source->id), [
                'kode_bank' => 'BANK-SALINAN',
                'guru_id' => $this->guruLain->id,
            ])
            ->assertRedirect(route('portal.question-banks.index'))
            ->assertSessionHas('status');

        $copy = BankSoal::query()->where('kode_bank', 'BANK-SALINAN')->firstOrFail();
        $this->assertSame($this->guruLain->id, $copy->guru_id);
        $this->assertTrue($copy->kelas->contains($this->kelas));
        $this->assertTrue($copy->kejuruan->contains($this->kejuruan));
        $question = $copy->butirSoal()->firstOrFail();
        $this->assertSame('<p>Soal sumber.</p>', $question->pertanyaan_html);
        $this->assertSame(1, $question->kunci_jawaban_json);
        $this->assertNotSame($questionImage, $question->gambar_soal_path);
        $this->assertNotSame($optionImage, $question->opsi_json['options'][0]['gambar_path']);
        Storage::disk('public')->assertExists($question->gambar_soal_path);
        Storage::disk('public')->assertExists($question->opsi_json['options'][0]['gambar_path']);

        $copiedFile = $copy->filePendukung()->firstOrFail();
        $this->assertSame('materi.pdf', $copiedFile->nama_file);
        $this->assertNotSame($supportingPath, $copiedFile->path_file);
        Storage::disk('public')->assertExists($copiedFile->path_file);
    }

    public function test_teacher_cannot_copy_another_teachers_bank(): void
    {
        $source = $this->createBank('BANK-RAHASIA', $this->guruLain);

        $this->actingAs($this->guru)
            ->post(route('portal.question-banks.copy', $source->id), [
                'kode_bank' => 'BANK-RAHASIA-SALIN',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('bank_soal', ['kode_bank' => 'BANK-RAHASIA-SALIN']);
    }

    public function test_student_cannot_access_bank_management(): void
    {
        $siswa = $this->createPengguna('siswa', 'siswa-bank-soal');

        $this->actingAs($siswa)
            ->get(route('portal.question-banks.index'))
            ->assertForbidden();
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'kode_bank' => 'BANK-TEST',
            'mapel_id' => $this->mapel->id,
            'guru_id' => $this->guru->id,
            'opsi_pg' => 4,
            'status_aktif' => '1',
            'kejuruan_ids' => [$this->kejuruan->id],
            'kelas_ids' => [$this->kelas->id],
            'komposisi' => [
                'PG' => ['created' => 10, 'shown' => 10, 'weight' => 40],
                'PG_KOMPLEKS' => ['created' => 5, 'shown' => 5, 'weight' => 15],
                'BENAR_SALAH' => ['created' => 5, 'shown' => 5, 'weight' => 15],
                'MENJODOHKAN' => ['created' => 5, 'shown' => 5, 'weight' => 10],
                'ISIAN_SINGKAT' => ['created' => 5, 'shown' => 5, 'weight' => 10],
                'ESAI' => ['created' => 2, 'shown' => 2, 'weight' => 10],
            ],
        ], $overrides);
    }

    private function createBank(string $kodeBank, Pengguna $guru): BankSoal
    {
        $bankSoal = BankSoal::query()->create([
            'kode_bank' => $kodeBank,
            'mapel_id' => $this->mapel->id,
            'guru_id' => $guru->id,
        ]);
        $bankSoal->kejuruan()->attach($this->kejuruan->id);
        $bankSoal->kelas()->attach($this->kelas->id);

        return $bankSoal;
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' Uji',
            'username' => $username,
            'password' => 'kata-sandi-rahasia',
            'level_akses' => $peran === 'admin' ? 'Admin' : ($peran === 'guru' ? 'Guru' : null),
            'nip' => $peran === 'guru' ? 'NIP-'.strtoupper(str_replace('-', '', $username)) : null,
            'no_peserta' => $peran === 'siswa' ? 'PESERTA-'.strtoupper(str_replace('-', '', $username)) : null,
        ]);
    }
}
