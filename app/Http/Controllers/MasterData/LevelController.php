<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\Level;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LevelController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'per_halaman' => ['nullable', Rule::in([10, 25, 50, 100])],
        ]);
        $perHalaman = (int) ($filters['per_halaman'] ?? 10);
        $cari = $filters['cari'] ?? null;

        $levels = Level::query()
            ->withCount(['kelas', 'pengguna'])
            ->when($cari, function ($query, $cari) {
                $query->where(function ($query) use ($cari) {
                    $query->where('kode', 'like', "%{$cari}%")
                        ->orWhere('nama', 'like', "%{$cari}%");
                });
            })
            ->orderBy('nama')
            ->paginate($perHalaman)
            ->withQueryString();

        return view('master-data.levels.index', compact('levels', 'cari', 'perHalaman'));
    }

    public function create(): View
    {
        return view('master-data.levels.form', [
            'level' => new Level(['status_aktif' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:10', 'unique:level,kode'],
            'nama' => ['required', 'string', 'max:255'],
            'status_aktif' => ['required', 'boolean'],
        ]);

        Level::query()->create($data);

        return redirect()
            ->route('portal.master-data.levels.index')
            ->with('status', 'Data level berhasil ditambahkan.');
    }

    public function edit(Level $level): View
    {
        return view('master-data.levels.form', compact('level'));
    }

    public function update(Request $request, Level $level): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:10', Rule::unique('level', 'kode')->ignore($level)],
            'nama' => ['required', 'string', 'max:255'],
            'status_aktif' => ['required', 'boolean'],
        ]);

        $level->update($data);

        return redirect()
            ->route('portal.master-data.levels.index')
            ->with('status', 'Data level berhasil diperbarui.');
    }

    public function destroy(Level $level): RedirectResponse
    {
        if ($level->kelas()->exists() || $level->pengguna()->exists()) {
            return back()->withErrors([
                'hapus' => 'Level tidak dapat dihapus karena masih digunakan oleh kelas atau pengguna.',
            ]);
        }

        $level->delete();

        return redirect()
            ->route('portal.master-data.levels.index')
            ->with('status', 'Data level berhasil dihapus.');
    }
}
