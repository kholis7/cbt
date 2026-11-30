<?php

namespace App\Http\Controllers;

use App\Models\BankSoal;
use App\Models\LogAktivitas;
use App\Models\PengaturanSistem;
use App\Services\AiQuestionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AiQuestionController extends Controller
{
    public function index(Request $request): View
    {
        $banks = $this->accessibleBanks($request)->with('mataPelajaran')->orderBy('kode_bank')->get();
        $selectedBank = $request->filled('bank') ? $banks->find($request->integer('bank')) : null;
        abort_if($request->filled('bank') && ! $selectedBank, 404);
        $draft = $request->session()->get('ai_questions');
        if (($draft['id'] ?? null) !== $request->query('draf')
            || ($draft['owner'] ?? null) !== $request->user()->id || ! $banks->contains('id', $draft['bank'])
            || ($selectedBank && $selectedBank->id !== $draft['bank'])) {
            $draft = null;
        }

        return view('portal.ai-generator', ['banks' => $banks, 'selectedBank' => $selectedBank, 'draft' => $draft, 'provider' => $this->provider()]);
    }

    public function generate(Request $request, AiQuestionService $service): RedirectResponse
    {
        $data = $request->validate([
            'bank' => 'required|integer',
            'opsi' => 'required|integer|in:4,5',
            'jumlah' => 'required|integer|in:5,10',
            'tujuan' => 'required|string|max:2000',
            'materi' => 'required|string|max:12000',
            'instruksi_tambahan' => 'nullable|string|max:2000',
            'referensi' => 'nullable|file|extensions:pdf,doc,docx|mimes:pdf,doc,docx|max:4096',
        ], [], ['tujuan' => 'capaian pembelajaran', 'materi' => 'materi / topik pembelajaran', 'instruksi_tambahan' => 'instruksi tambahan']);
        $bank = $this->accessibleBanks($request)->findOrFail($data['bank']);
        $options = (int) $data['opsi'];
        $this->checkOptions($bank, $options);
        $provider = $this->provider();
        $reference = $request->file('referensi');
        $questions = $service->generate(
            $provider,
            $data['materi'],
            (int) $data['jumlah'],
            $options,
            $data['tujuan'],
            $reference ? $service->material($reference) : null,
            $data['instruksi_tambahan'] ?? null,
        );
        $draftId = (string) Str::uuid();
        $request->session()->put('ai_questions', [
            'id' => $draftId,
            'owner' => $request->user()->id,
            'bank' => $bank->id,
            'options' => $options,
            'provider' => $provider,
            'questions' => $questions,
        ]);

        return redirect()->route('portal.ai-generator.index', ['bank' => $bank->id, 'draf' => $draftId])->withFragment('draft-title');
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate(['draft' => 'required|uuid']);
        $draft = $request->session()->get('ai_questions');
        if (($draft['id'] ?? null) !== $data['draft'] || $draft['owner'] !== $request->user()->id) {
            throw ValidationException::withMessages(['draft' => 'Draf tidak tersedia. Buat draf baru.']);
        }
        $selected = $request->validate([
            'soal' => ['required', 'array', 'list', 'min:1'],
            'soal.*' => ['required', 'integer', 'distinct', Rule::in(array_keys($draft['questions']))],
        ], ['soal.required' => 'Pilih minimal satu soal untuk disimpan.']);
        $questions = array_intersect_key($draft['questions'], array_flip($selected['soal']));
        DB::transaction(function () use ($draft, $request, $questions) {
            $bank = $this->accessibleBanks($request)->lockForUpdate()->findOrFail($draft['bank']);
            $this->checkOptions($bank, $draft['options']);
            foreach ($questions as $question) {
                $bank->butirSoal()->create([
                    'tipe_soal' => 'PG',
                    'pertanyaan_html' => '<p>'.e(trim($question['prompt'])).'</p>',
                    'opsi_json' => ['options' => array_map(fn ($option) => ['teks' => trim($option), 'gambar_path' => null], $question['options'])],
                    'kunci_jawaban_json' => (int) $question['correct'],
                    'bobot_poin' => 1,
                ]);
            }
            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menyimpan soal hasil AI ke bank '.$bank->kode_bank,
                'tipe' => 'success',
            ]);
        });
        $request->session()->forget('ai_questions');

        return redirect()->route('portal.question-banks.questions.index', $draft['bank'])
            ->with('status', count($questions).' soal AI terpilih berhasil disimpan.');
    }

    private function accessibleBanks(Request $request): Builder
    {
        $user = $request->user();

        return BankSoal::query()->when($user->peran === 'guru', fn (Builder $query) => $query->where('guru_id', $user->id));
    }

    private function provider(): string
    {
        $provider = PengaturanSistem::query()->find(1)?->provider_ai ?? 'Gemini 2.5 Pro';

        return $provider === 'Claude 3.5 Sonnet' ? 'Claude Sonnet' : $provider;
    }

    private function checkOptions(BankSoal $bank, int $options): void
    {
        if ($bank->opsi_pg !== $options) {
            throw ValidationException::withMessages(['opsi' => "Bank soal ini menggunakan {$bank->opsi_pg} opsi PG."]);
        }
    }
}
