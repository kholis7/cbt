<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Pengumuman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PengumumanController extends Controller
{
    public function index(): View
    {
        return view('announcements.index', [
            'pengumuman' => Pengumuman::query()
                ->with('penulis')
                ->latest()
                ->paginate(10),
        ]);
    }

    public function create(): View
    {
        return view('announcements.form', [
            'pengumuman' => new Pengumuman(['prioritas' => 'Info']),
        ]);
    }

    public function edit(Pengumuman $pengumuman): View
    {
        return view('announcements.form', compact('pengumuman'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string'],
            'prioritas' => ['required', 'in:Penting,Info'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $pengumuman = $request->user()->pengumumanDitulis()->create($data);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Membuat pengumuman: '.$pengumuman->judul,
                'tipe' => 'success',
            ]);
        });

        return redirect()
            ->route('portal.announcements.index')
            ->with('status', 'Pengumuman berhasil diterbitkan.');
    }

    public function update(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string'],
            'prioritas' => ['required', 'in:Penting,Info'],
        ]);

        DB::transaction(function () use ($request, $data, $pengumuman) {
            $pengumuman->update($data);

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Memperbarui pengumuman: '.$pengumuman->judul,
                'tipe' => 'info',
            ]);
        });

        return redirect()
            ->route('portal.announcements.index')
            ->with('status', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Request $request, Pengumuman $pengumuman): RedirectResponse
    {
        DB::transaction(function () use ($request, $pengumuman) {
            $judul = $pengumuman->judul;
            $pengumuman->delete();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Menghapus pengumuman: '.$judul,
                'tipe' => 'warning',
            ]);
        });

        return back()->with('status', 'Pengumuman berhasil dihapus.');
    }
}
