<?php

namespace App\Http\Controllers;

use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HasilUjianSiswaController extends Controller
{
    public function index(Request $request): View
    {
        $attempts = UjianPeserta::query()
            ->where('siswa_id', $request->user()->id)
            ->where('status', 'Selesai')
            ->with(['jadwal.bankSoal.mataPelajaran', 'jadwal.jenisUjian'])
            ->orderByDesc('selesai_pada')
            ->paginate(15);

        return view('hasil-ujian-siswa.index', compact('attempts'));
    }

    public function ranking(Request $request, UjianPeserta $ujianPeserta): View
    {
        $attempt = UjianPeserta::query()
            ->whereKey($ujianPeserta->id)
            ->where('siswa_id', $request->user()->id)
            ->where('status', 'Selesai')
            ->with(['siswa.kelas', 'jadwal.bankSoal.mataPelajaran', 'jadwal.jenisUjian'])
            ->firstOrFail();

        abort_unless($attempt->jadwal->tampil_hasil && $attempt->nilai_akhir !== null, 404);

        $rankings = collect();
        if ($attempt->siswa->kelas_id !== null) {
            $rankings = UjianPeserta::query()
                ->where(fn (Builder $query) => $query->where('status', 'Selesai')->orWhereNotNull('mulai_pada'))
                ->whereHas('jadwal', fn (Builder $query) => $query
                    ->where('jenis_ujian_id', $attempt->jadwal->jenis_ujian_id)
                    ->where('tampil_hasil', true)
                    ->whereHas('bankSoal', fn (Builder $bank) => $bank->where('mapel_id', $attempt->jadwal->bankSoal->mapel_id)))
                ->whereHas('siswa', fn (Builder $query) => $query->where('kelas_id', $attempt->siswa->kelas_id))
                ->with('siswa.kelas')
                ->orderByDesc('mulai_pada')
                ->orderByDesc('id')
                ->get()
                ->unique('siswa_id')
                ->sort(function (UjianPeserta $left, UjianPeserta $right): int {
                    $leftScore = $left->status === 'Selesai' ? (float) ($left->nilai_akhir ?? -1) : -1;
                    $rightScore = $right->status === 'Selesai' ? (float) ($right->nilai_akhir ?? -1) : -1;

                    return ($rightScore <=> $leftScore) ?: ($left->siswa_id <=> $right->siswa_id);
                })->values();
        }

        return view('hasil-ujian-siswa.ranking', compact('attempt', 'rankings'));
    }
}
