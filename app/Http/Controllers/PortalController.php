<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Pengumuman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $pengguna = Auth::user();
        $pengguna->loadMissing('kelas');

        if ($pengguna->peran === 'guru') {
            return redirect()->route('portal.question-banks.index');
        }

        if ($pengguna->peran === 'siswa') {
            return redirect()->route('portal.student-exams.index');
        }

        $bankSoalTersedia = Schema::hasTable('bank_soal');
        $nilaiTersedia = Schema::hasTable('ujian_peserta');

        return view('portal.index', [
            'pengguna' => $pengguna,
            'jumlahSiswa' => Pengguna::query()->where('peran', 'siswa')->count(),
            'jumlahBankSoal' => $bankSoalTersedia ? DB::table('bank_soal')->count() : null,
            'jumlahNilai' => $nilaiTersedia ? DB::table('ujian_peserta')->whereNotNull('nilai_akhir')->count() : null,
            'jumlahMataPelajaran' => MataPelajaran::query()->count(),
            'pengumuman' => Pengumuman::query()->with('penulis')->latest()->limit(8)->get(),
            'logAktivitas' => LogAktivitas::query()->latest()->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function clearLogs(Request $request): RedirectResponse
    {
        $request->validate(['konfirmasi' => ['required', 'accepted']]);
        $count = LogAktivitas::query()->delete();

        return redirect()->route('portal.home')->with('status_log', "{$count} log aktivitas dihapus.");
    }

    public function profile(Request $request): View
    {
        $pengguna = $request->user()->loadMissing('kelas');

        return view('portal.profile', compact('pengguna'));
    }

    public function feature(Request $request, string $feature): View|RedirectResponse
    {
        $pengguna = $request->user();
        $pengguna->loadMissing('kelas');

        if ($pengguna->peran === 'guru' && $feature === 'ai-generator') {
            return redirect()->route('portal.ai-generator.index');
        }
        if ($pengguna->peran === 'guru' && $feature === 'essay-grading') {
            return redirect()->route('portal.teacher-grading.essays.index');
        }
        if ($pengguna->peran === 'guru' && $feature === 'teacher-grades') {
            return redirect()->route('portal.teacher-grading.grades.index');
        }
        if ($pengguna->peran === 'siswa' && $feature === 'exam-results') {
            return redirect()->route('portal.student-results.index');
        }
        if ($pengguna->peran === 'admin' && $feature === 'reports') {
            return redirect()->route('portal.reports.index');
        }
        if ($pengguna->peran === 'admin' && $feature === 'print-attendance') {
            return redirect()->route('portal.print.attendance');
        }
        if ($pengguna->peran === 'admin' && $feature === 'print-cards') {
            return redirect()->route('portal.print.cards');
        }

        return $this->featureView($feature, $pengguna);
    }

    private function featureView(string $feature, Pengguna $pengguna): View
    {
        $fiturPerPeran = [
            'admin' => [
                'reports' => 'Rekap Nilai',
                'print-attendance' => 'Cetak Daftar Hadir',
                'print-cards' => 'Cetak Kartu Peserta Ujian',
            ],
            'guru' => [
                'ai-generator' => 'AI Question Generator',
            ],
            'siswa' => [
                'exam-results' => 'Hasil Ujian',
            ],
        ];

        abort_unless(isset($fiturPerPeran[$pengguna->peran][$feature]), 404);

        return view('portal.feature', [
            'pengguna' => $pengguna,
            'feature' => $feature,
            'featureTitle' => $fiturPerPeran[$pengguna->peran][$feature],
        ]);
    }
}
