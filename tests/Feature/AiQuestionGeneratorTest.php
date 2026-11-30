<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Services\AiQuestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class AiQuestionGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_reviews_and_saves_generated_questions_once(): void
    {
        $this->withoutVite();
        $teacher = $this->teacher('guru-ai');
        $bank = $this->bank($teacher);
        config(['ai-questions.gemini.key' => 'test-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['questions' => [
                ['prompt' => '<b>Contoh soal</b>', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 2],
                ['prompt' => 'Soal yang dilewati', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 1],
            ] + array_fill(2, 3, ['prompt' => 'Soal lain', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 0])])]]]]],
        ])]);

        $url = route('portal.ai-generator.index', ['bank' => $bank->id]);
        $response = $this->actingAs($teacher)->post(route('portal.ai-generator.generate'), $this->requestData($bank));
        $draftId = session('ai_questions.id');
        $previewUrl = route('portal.ai-generator.index', ['bank' => $bank->id, 'draf' => $draftId]);
        $response->assertRedirect($previewUrl.'#draft-title');
        Http::assertSent(fn ($request) => json_decode($request['contents'][0]['parts'][0]['text'], true) === [
            'tujuan' => 'Memahami materi',
            'materi' => 'Topik CBT',
            'referensi' => 'Materi ajar CBT.',
            'instruksi_tambahan' => 'Buat soal berbasis HOTS dengan studi kasus.',
        ]);
        $this->assertDatabaseCount('butir_soal', 0);
        $this->get($url)->assertOk()->assertDontSee('Tinjau 5 soal');
        $this->get($previewUrl)->assertOk()->assertSee('Tinjau 5 soal')
            ->assertSee('2. Soal yang dilewati')->assertSee('D.')
            ->assertSee('Capaian Pembelajaran')->assertSee('Materi / Topik Pembelajaran')->assertSee('Instruksi Tambahan');
        $data = ['draft' => session('ai_questions.id')];
        $this->post(route('portal.ai-generator.save'), $data)->assertSessionHasErrors('soal');
        $this->post(route('portal.ai-generator.save'), $data + ['soal' => [9]])->assertSessionHasErrors('soal.0');
        $this->post(route('portal.ai-generator.save'), $data + ['soal' => [0]])
            ->assertRedirect(route('portal.question-banks.questions.index', $bank));
        $this->post(route('portal.ai-generator.save'), $data)->assertSessionHasErrors('draft');
        $this->assertDatabaseCount('butir_soal', 1);
        $question = $bank->butirSoal()->firstOrFail();
        $this->assertSame(2, $question->kunci_jawaban_json);
        $this->assertSame('<p>&lt;b&gt;Contoh soal&lt;/b&gt;</p>', $question->pertanyaan_html);
    }

    public function test_admin_can_open_generator_for_a_teachers_bank_from_add_questions(): void
    {
        $this->withoutVite();
        $bank = $this->bank($this->teacher('guru-pemilik-bank-ai'));
        $admin = Pengguna::create(['nama' => 'Admin AI', 'username' => 'admin-ai', 'password' => 'password', 'peran' => 'admin']);
        $url = route('portal.ai-generator.index', ['bank' => $bank->id]);
        $this->actingAs($admin)->get(route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'tambah' => 1]))
            ->assertOk()->assertSee('Buat Soal (AI)')->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Capaian Pembelajaran');
        $student = Pengguna::create(['nama' => 'Siswa AI', 'username' => 'siswa-ai', 'password' => 'password', 'peran' => 'siswa']);
        $this->actingAs($student)->get($url)->assertForbidden();
    }

    public function test_teacher_cannot_generate_for_another_teachers_bank(): void
    {
        Http::fake();
        $bank = $this->bank($this->teacher('pemilik'));
        $this->actingAs($this->teacher('guru-lain'))
            ->post(route('portal.ai-generator.generate'), $this->requestData($bank))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_teacher_can_generate_without_uploading_a_reference(): void
    {
        $teacher = $this->teacher('guru-tanpa-file');
        $bank = $this->bank($teacher);
        config(['ai-questions.gemini.key' => 'test-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['questions' => array_fill(0, 5,
                ['prompt' => 'Contoh soal', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 0],
            )])]]]]],
        ])]);

        $data = ['bank' => $bank->id, 'jumlah' => 5, 'opsi' => 4, 'tujuan' => 'Memahami materi', 'materi' => 'Topik CBT'];
        $this->actingAs($teacher)->post(route('portal.ai-generator.generate'), array_replace($data, ['jumlah' => 11]))
            ->assertSessionHasErrors('jumlah');
        Http::assertNothingSent();
        $this->post(route('portal.ai-generator.generate'), $data)->assertRedirect()->assertSessionHas('ai_questions.questions');
        Http::assertSent(fn ($request) => json_decode($request['contents'][0]['parts'][0]['text'], true) === [
            'tujuan' => 'Memahami materi', 'materi' => 'Topik CBT', 'referensi' => null,
            'instruksi_tambahan' => null,
        ]);
    }

    public function test_extracts_pdf_text(): void
    {
        $stream = 'BT /F1 12 Tf 20 30 Td (Materi PDF CBT.) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 6\n".$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF\n";

        $file = UploadedFile::fake()->createWithContent('materi.pdf', $pdf);
        $this->assertSame('Materi PDF CBT.', app(AiQuestionService::class)->material($file));
    }

    private function teacher(string $username): Pengguna
    {
        return Pengguna::create(['nama' => $username, 'username' => $username, 'password' => 'password', 'peran' => 'guru']);
    }

    private function bank(Pengguna $teacher): BankSoal
    {
        $subject = MataPelajaran::create(['kode_mapel' => 'AI', 'nama_mapel' => 'Materi AI']);

        return BankSoal::create(['kode_bank' => 'AI', 'mapel_id' => $subject->id, 'guru_id' => $teacher->id, 'opsi_pg' => 4, 'komposisi_json' => []]);
    }

    private function requestData(BankSoal $bank): array
    {
        $word = new PhpWord;
        $word->addSection()->addText('Materi ajar CBT.');
        $path = tempnam(sys_get_temp_dir(), 'cbt-word-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);
            $upload = UploadedFile::fake()->createWithContent('materi.docx', file_get_contents($path));
        } finally {
            unlink($path);
        }

        return ['bank' => $bank->id, 'jumlah' => 5, 'opsi' => 4, 'tujuan' => 'Memahami materi', 'materi' => 'Topik CBT', 'referensi' => $upload, 'instruksi_tambahan' => 'Buat soal berbasis HOTS dengan studi kasus.'];
    }
}
