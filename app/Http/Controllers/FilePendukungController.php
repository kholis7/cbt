<?php

namespace App\Http\Controllers;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\FilePendukung;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class FilePendukungController extends Controller
{
    private const MAX_SIZE_KB = 20480;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'bank_soal_id' => ['nullable', 'integer', Rule::exists('bank_soal', 'id')],
        ]);
        $banks = $this->banksForUser($request->user())
            ->with('mataPelajaran')
            ->orderBy('kode_bank')
            ->get();
        $files = FilePendukung::query()
            ->whereIn('kode_bank', $banks->pluck('kode_bank'))
            ->with('bankSoal.mataPelajaran')
            ->when($filters['bank_soal_id'] ?? null, function (Builder $query, int $bankId) use ($banks) {
                $kodeBank = $banks->firstWhere('id', $bankId)?->kode_bank;
                $query->where('kode_bank', $kodeBank ?? '');
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $questionMedia = ButirSoal::query()
            ->whereIn('bank_soal_id', $banks->modelKeys())
            ->when($filters['bank_soal_id'] ?? null, fn (Builder $query, int $bankId) => $query->where('bank_soal_id', $bankId))
            ->where(function (Builder $query) {
                $query->whereNotNull('gambar_soal_path')
                    ->orWhereJsonLength('media_json->soal', '>', 0)
                    ->orWhereJsonLength('media_json->opsi', '>', 0);
                foreach (range(0, 4) as $index) {
                    $query->orWhereNotNull("opsi_json->options[$index]->gambar_path");
                }
            })
            ->with('bankSoal:id,kode_bank')
            ->orderBy('bank_soal_id')->orderBy('id')
            ->paginate(20, pageName: 'media_page')->withQueryString();

        return view('file-pendukung.index', [
            'banks' => $banks,
            'files' => $files,
            'questionMedia' => $questionMedia,
            'selectedBankId' => (int) ($filters['bank_soal_id'] ?? 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bank_soal_id' => ['required', 'integer', Rule::exists('bank_soal', 'id')],
            'file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,gif,mp3,wav,pdf,doc,docx,txt,mp4',
                'max:'.self::MAX_SIZE_KB,
            ],
        ]);

        $bank = $this->banksForUser($request->user())->findOrFail($validated['bank_soal_id']);
        $path = $this->storeFile($validated['file'], $bank->id);

        try {
            DB::transaction(function () use ($request, $bank, $validated, $path) {
                FilePendukung::query()->create([
                    'nama_file' => $validated['file']->getClientOriginalName(),
                    'path_file' => $path,
                    'tipe_file' => $validated['file']->getMimeType() ?: 'application/octet-stream',
                    'ukuran_kb' => (int) ceil($validated['file']->getSize() / 1024),
                    'kode_bank' => $bank->kode_bank,
                ]);

                LogAktivitas::query()->create([
                    'aktor' => $request->user()->nama,
                    'aksi' => 'Mengunggah file pendukung '.$validated['file']->getClientOriginalName().' ke bank '.$bank->kode_bank,
                    'tipe' => 'success',
                ]);
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFile($path);
            throw $exception;
        }

        return redirect()
            ->route('portal.supporting-files.index', array_filter(['bank_soal_id' => $bank->id]))
            ->with('status', 'File pendukung berhasil diunggah.');
    }

    public function destroy(Request $request, int $file): RedirectResponse
    {
        $record = FilePendukung::query()
            ->whereIn('kode_bank', $this->banksForUser($request->user())->select('kode_bank'))
            ->with('bankSoal')
            ->findOrFail($file);
        $bank = $record->bankSoal;

        abort_unless($bank && $this->isManagedPath($record->path_file, $bank->id), 404);

        DB::transaction(function () use ($request, $record, $bank) {
            $fileName = $record->nama_file;
            $record->delete();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menghapus file pendukung '.$fileName.' dari bank '.$bank->kode_bank,
                'tipe' => 'warning',
            ]);
        });

        $this->deleteStoredFile($record->path_file);

        return redirect()
            ->route('portal.supporting-files.index', ['bank_soal_id' => $bank->id])
            ->with('status', 'File pendukung berhasil dihapus.');
    }

    private function banksForUser(Pengguna $user): Builder
    {
        return BankSoal::query()
            ->when($user->peran === 'guru', fn (Builder $query) => $query->where('guru_id', $user->id));
    }

    private function storeFile(UploadedFile $file, int $bankId): string
    {
        $path = $file->store("bank-soal/{$bankId}/supporting", 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('File pendukung gagal disimpan ke disk public.');
        }

        return $path;
    }

    private function isManagedPath(string $path, int $bankId): bool
    {
        return str_starts_with($path, "bank-soal/{$bankId}/supporting/");
    }

    private function deleteStoredFile(string $path): void
    {
        try {
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('File pendukung gagal dihapus dari disk public.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('File pendukung gagal dihapus dari disk public.', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
