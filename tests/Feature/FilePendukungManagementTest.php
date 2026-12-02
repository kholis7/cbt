<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\FilePendukung;
use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class FilePendukungManagementTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Pengguna $guru;

    private Pengguna $guruLain;

    private BankSoal $bank;

    private BankSoal $bankGuruLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        $this->admin = $this->createPengguna('admin', 'admin-file-support');
        $this->guru = $this->createPengguna('guru', 'guru-file-support');
        $this->guruLain = $this->createPengguna('guru', 'guru-file-support-lain');
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MAP-FILE',
            'nama_mapel' => 'Informatika',
        ]);
        $this->bank = BankSoal::query()->create([
            'kode_bank' => 'BANK-FILE',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guru->id,
        ]);
        $this->bankGuruLain = BankSoal::query()->create([
            'kode_bank' => 'BANK-FILE-LAIN',
            'mapel_id' => $mapel->id,
            'guru_id' => $this->guruLain->id,
        ]);
    }

    public function test_existing_question_and_option_media_are_visible_only_to_bank_authorized_users(): void
    {
        $path = "bank-soal/{$this->bank->id}/questions/opsi-a.png";
        $zipMedia = 'referensi-gambar.png';
        Storage::disk('public')->put("bank-soal/{$this->bank->id}/media/".hash('sha256', $zipMedia).'.png', 'gambar');
        $question = $this->bank->butirSoal()->create([
            'tipe_soal' => 'PG', 'pertanyaan_html' => 'Soal dengan gambar', 'nomor_impor' => 7,
            'opsi_json' => ['options' => [['teks' => 'Opsi A', 'gambar_path' => $path]]],
        ]);
        $this->bank->butirSoal()->create([
            'tipe_soal' => 'ESAI', 'pertanyaan_html' => 'Soal dengan media ZIP',
            'media_json' => ['soal' => [$zipMedia]],
        ]);
        $other = $this->bankGuruLain->butirSoal()->create([
            'tipe_soal' => 'PG', 'pertanyaan_html' => 'Soal lain',
            'gambar_soal_path' => 'bank-soal/'.$this->bankGuruLain->id.'/questions/rahasia.png',
        ]);

        $index = route('portal.supporting-files.index');
        $edit = route('portal.question-banks.questions.edit', [$this->bank->id, $question->id]);
        $this->actingAs($this->guru)->get($index)->assertOk()->assertSee($edit)
            ->assertSee('Soal 7')->assertSee($path)->assertSee($zipMedia)->assertDontSee($other->gambar_soal_path);
        $this->actingAs($this->admin)->get($index)->assertOk()->assertSee($other->gambar_soal_path);
    }

    public function test_teacher_can_upload_and_delete_a_supporting_file(): void
    {
        $this->actingAs($this->guru)
            ->get(route('portal.supporting-files.index'))
            ->assertOk()
            ->assertSee('File Pendukung Ujian')
            ->assertSee('BANK-FILE')
            ->assertDontSee('BANK-FILE-LAIN');

        $this->post(route('portal.supporting-files.store'), [
            'bank_soal_id' => $this->bank->id,
            'file' => UploadedFile::fake()->create('materi.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('portal.supporting-files.index', ['bank_soal_id' => $this->bank->id]))
            ->assertSessionHas('status');

        $file = FilePendukung::query()->firstOrFail();
        $this->assertSame($this->bank->kode_bank, $file->kode_bank);
        $this->assertSame('materi.pdf', $file->nama_file);
        $this->assertSame(120, $file->ukuran_kb);
        Storage::disk('public')->assertExists($file->path_file);

        $this->delete(route('portal.supporting-files.destroy', $file->id))
            ->assertRedirect(route('portal.supporting-files.index', ['bank_soal_id' => $this->bank->id]))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('file_pendukung', ['id' => $file->id]);
        Storage::disk('public')->assertMissing($file->path_file);
    }

    public function test_teacher_cannot_upload_or_delete_files_for_another_teachers_bank(): void
    {
        $this->actingAs($this->guru)
            ->post(route('portal.supporting-files.store'), [
                'bank_soal_id' => $this->bankGuruLain->id,
                'file' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf'),
            ])
            ->assertNotFound();

        $path = "bank-soal/{$this->bankGuruLain->id}/supporting/materi.pdf";
        Storage::disk('public')->put($path, 'document');
        $record = FilePendukung::query()->create([
            'nama_file' => 'materi.pdf',
            'path_file' => $path,
            'tipe_file' => 'application/pdf',
            'ukuran_kb' => 1,
            'kode_bank' => $this->bankGuruLain->kode_bank,
        ]);

        $this->delete(route('portal.supporting-files.destroy', $record->id))
            ->assertNotFound();

        $this->assertDatabaseHas('file_pendukung', ['id' => $record->id]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_supporting_upload_rejects_unapproved_extensions_and_large_files(): void
    {
        $this->actingAs($this->guru);

        $this->from(route('portal.supporting-files.index'))
            ->post(route('portal.supporting-files.store'), [
                'bank_soal_id' => $this->bank->id,
                'file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
            ])
            ->assertSessionHasErrors('file');

        $this->from(route('portal.supporting-files.index'))
            ->post(route('portal.supporting-files.store'), [
                'bank_soal_id' => $this->bank->id,
                'file' => UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('file_pendukung', 0);
    }

    public function test_new_supporting_file_is_removed_when_database_transaction_fails(): void
    {
        LogAktivitas::creating(function () {
            throw new RuntimeException('Simulated activity-log failure.');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($this->guru)
                ->post(route('portal.supporting-files.store'), [
                    'bank_soal_id' => $this->bank->id,
                    'file' => UploadedFile::fake()->create('rollback.pdf', 10, 'application/pdf'),
                ]);

            $this->fail('The simulated activity-log failure should be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated activity-log failure.', $exception->getMessage());
        }

        $this->assertDatabaseCount('file_pendukung', 0);
        $this->assertSame([], Storage::disk('public')->allFiles("bank-soal/{$this->bank->id}/supporting"));
    }

    private function createPengguna(string $peran, string $username): Pengguna
    {
        return Pengguna::query()->create([
            'peran' => $peran,
            'nama' => ucfirst($peran).' File',
            'username' => $username,
            'password' => 'kata-sandi-rahasia',
            'level_akses' => $peran === 'admin' ? 'Admin' : 'Guru',
            'nip' => $peran === 'guru' ? 'NIP-'.strtoupper(str_replace('-', '', $username)) : null,
        ]);
    }
}
