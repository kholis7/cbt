<?php

use App\Http\Controllers\AiQuestionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BankSoalController;
use App\Http\Controllers\ButirSoalController;
use App\Http\Controllers\CetakUjianController;
use App\Http\Controllers\FilePendukungController;
use App\Http\Controllers\HasilUjianSiswaController;
use App\Http\Controllers\JadwalUjianController;
use App\Http\Controllers\LegerNilaiController;
use App\Http\Controllers\MasterData\LevelController;
use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Controllers\MasterData\MasterDataImportController;
use App\Http\Controllers\MasterData\PenggunaController;
use App\Http\Controllers\MonitoringPesertaController;
use App\Http\Controllers\PengumumanController;
use App\Http\Controllers\PenilaianGuruController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\RekapNilaiController;
use App\Http\Controllers\Settings\IdentitasSekolahController;
use App\Http\Controllers\Settings\KosongkanDataController;
use App\Http\Controllers\Settings\PengaturanSistemController;
use App\Http\Controllers\UjianSiswaController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware(['auth', 'peran:admin,guru'])
    ->prefix('/portal/ai-generator')
    ->name('portal.ai-generator.')
    ->controller(AiQuestionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/buat', 'generate')->middleware('throttle:3,1')->block(65, 5)->name('generate');
        Route::post('/simpan', 'save')->block(20, 5)->name('save');
    });

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'peran:admin,guru,siswa'])->group(function () {
    Route::get('/portal', [PortalController::class, 'index'])->name('portal.home');
    Route::get('/portal/profil', [PortalController::class, 'profile'])->name('portal.profile');
    Route::get('/portal/fitur/{feature}', [PortalController::class, 'feature'])->name('portal.feature');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'peran:admin,guru'])
    ->prefix('/portal/bank-soal')
    ->name('portal.question-banks.')
    ->controller(BankSoalController::class)
    ->group(function () {
        Route::prefix('/{bankSoal}/soal')
            ->whereNumber('bankSoal')
            ->name('questions.')
            ->controller(ButirSoalController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/word/template', 'wordTemplate')->name('word.template');
                Route::post('/word/preview', 'wordPreview')->name('word.preview');
                Route::post('/word/confirm', 'wordConfirm')->name('word.confirm');
                Route::get('/template', 'template')->name('template');
                Route::post('/import', 'import')->name('import');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{question}/edit', 'edit')->whereNumber('question')->name('edit');
                Route::put('/{question}', 'update')->whereNumber('question')->name('update');
                Route::delete('/', 'destroyAll')->name('destroy-all');
                Route::delete('/{question}', 'destroy')->whereNumber('question')->name('destroy');
            });

        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{bankSoal}/copy', 'copy')->whereNumber('bankSoal')->name('copy');
        Route::get('/{bankSoal}/edit', 'edit')->whereNumber('bankSoal')->name('edit');
        Route::put('/{bankSoal}', 'update')->whereNumber('bankSoal')->name('update');
        Route::delete('/{bankSoal}', 'destroy')->whereNumber('bankSoal')->name('destroy');
    });

Route::middleware(['auth', 'peran:admin,guru'])
    ->prefix('/portal/file-pendukung')
    ->name('portal.supporting-files.')
    ->controller(FilePendukungController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{file}', 'destroy')->whereNumber('file')->name('destroy');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/pengumuman')
    ->name('portal.announcements.')
    ->controller(PengumumanController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{pengumuman}/edit', 'edit')->name('edit');
        Route::put('/{pengumuman}', 'update')->name('update');
        Route::delete('/{pengumuman}', 'destroy')->name('destroy');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/jadwal-ujian')
    ->name('portal.schedules.')
    ->controller(JadwalUjianController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/token/perbarui', 'refreshToken')->name('token.refresh');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{schedule}/peserta', 'participants')->whereNumber('schedule')->name('participants');
        Route::post('/{schedule}/peserta/selesai-semua', 'finishParticipants')->whereNumber('schedule')->name('participants.finish');
        Route::get('/{schedule}/edit', 'edit')->whereNumber('schedule')->name('edit');
        Route::put('/{schedule}', 'update')->whereNumber('schedule')->name('update');
        Route::delete('/{schedule}', 'destroy')->whereNumber('schedule')->name('destroy');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/monitoring-peserta')
    ->name('portal.monitoring.')
    ->controller(MonitoringPesertaController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{ujianPeserta}/buka-kunci', 'unlock')->whereNumber('ujianPeserta')->name('unlock');
        Route::post('/{ujianPeserta}/akhiri-login', 'endLogin')->whereNumber('ujianPeserta')->name('end-login');
        Route::get('/siswa', 'studentLogins')->name('students.index');
        Route::post('/siswa/akhiri-semua', 'endAllStudentLogins')->name('students.end-all');
        Route::post('/siswa/akhiri-terpilih', 'endSelectedStudentLogins')->name('students.end-selected');
        Route::post('/siswa/{siswaId}/akhiri-login', 'endStudentLogin')->whereNumber('siswaId')->name('students.end-login');
        Route::post('/{ujianPeserta}/reset', 'reset')->whereNumber('ujianPeserta')->name('reset');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/rekap-nilai')
    ->name('portal.reports.')
    ->controller(RekapNilaiController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/ekspor.xlsx', 'exportExcel')->name('export.xlsx');
        Route::get('/ekspor.csv', 'export')->name('export');
        Route::get('/{ujianPeserta}/jawaban', 'showAttempt')->whereNumber('ujianPeserta')->name('answers.show');
        Route::get('/{ujianPeserta}/esai', 'essayShow')->whereNumber('ujianPeserta')->name('essays.show');
        Route::put('/{ujianPeserta}/esai', 'essayUpdate')->whereNumber('ujianPeserta')->name('essays.update');
        Route::post('/{ujianPeserta}/ulang', 'retry')->whereNumber('ujianPeserta')->name('retry');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/cetak')
    ->name('portal.print.')
    ->controller(CetakUjianController::class)
    ->group(function () {
        Route::get('/daftar-hadir', 'attendance')->name('attendance');
        Route::get('/berita-acara', 'minutes')->name('minutes');
        Route::get('/nilai', 'grades')->name('grades');
        Route::get('/nilai/ekspor/{schedule}', 'exportGrades')->whereNumber('schedule')->name('grades.export');
        Route::get('/kartu-login', 'loginCards')->name('login-cards');
        Route::get('/kartu-peserta', 'cards')->name('cards');
        Route::get('/jadwal', 'scheduleCards')->name('schedule-cards');
        Route::get('/denah-tempat-duduk', 'seatingChart')->name('seating-chart');
    });

Route::middleware(['auth', 'peran:siswa'])
    ->prefix('/portal/hasil-ujian')
    ->name('portal.student-results.')
    ->controller(HasilUjianSiswaController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{ujianPeserta}/peringkat', 'ranking')->whereNumber('ujianPeserta')->name('ranking');
    });

Route::middleware(['auth', 'peran:siswa'])
    ->prefix('/portal/ruang-ujian')
    ->name('portal.student-exams.')
    ->controller(UjianSiswaController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{schedule}/mulai', 'start')->whereNumber('schedule')->name('start');
        Route::get('/sesi/{ujianPeserta}', 'show')->whereNumber('ujianPeserta')->name('show');
        Route::post('/sesi/{ujianPeserta}/heartbeat', 'heartbeat')->whereNumber('ujianPeserta')->name('heartbeat');
        Route::post('/sesi/{ujianPeserta}/jawaban', 'saveAnswer')->whereNumber('ujianPeserta')->name('answer.save');
        Route::post('/sesi/{ujianPeserta}/fokus/mulai', 'focusStart')->whereNumber('ujianPeserta')->name('focus.start');
        Route::post('/sesi/{ujianPeserta}/fokus/periksa', 'focusCheck')->whereNumber('ujianPeserta')->name('focus.check');
        Route::post('/sesi/{ujianPeserta}/kumpulkan', 'submit')->whereNumber('ujianPeserta')->name('submit');
    });

Route::middleware(['auth', 'peran:guru'])
    ->prefix('/portal/penilaian')
    ->name('portal.teacher-grading.')
    ->controller(PenilaianGuruController::class)
    ->group(function () {
        Route::get('/esai', 'essayIndex')->name('essays.index');
        Route::get('/esai/{ujianPeserta}', 'essayShow')->whereNumber('ujianPeserta')->name('essays.show');
        Route::put('/esai/{ujianPeserta}', 'essayUpdate')->whereNumber('ujianPeserta')->name('essays.update');
        Route::get('/nilai', 'grades')->name('grades.index');
        Route::get('/nilai/ekspor', 'export')->name('grades.export');
        Route::get('/nilai/{ujianPeserta}', 'showAttempt')->whereNumber('ujianPeserta')->name('grades.show');
    });

Route::middleware(['auth', 'peran:guru'])
    ->prefix('/portal/penilaian/leger')
    ->name('portal.teacher-grading.ledger.')
    ->controller(LegerNilaiController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/ekspor', 'export')->name('export');
    });

Route::middleware(['auth', 'peran:admin'])
    ->delete('/portal/log-aktivitas', [PortalController::class, 'clearLogs'])
    ->name('portal.logs.clear');

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/pengaturan')
    ->name('portal.settings.')
    ->group(function () {
        Route::get('/sistem', [PengaturanSistemController::class, 'edit'])->name('system.edit');
        Route::put('/sistem', [PengaturanSistemController::class, 'update'])->name('system.update');
        Route::get('/kosongkan-data', [KosongkanDataController::class, 'index'])->name('clear-data.index');
        Route::post('/kosongkan-data', [KosongkanDataController::class, 'store'])->middleware('throttle:5,1')->name('clear-data.store');
        Route::get('/identitas-sekolah', [IdentitasSekolahController::class, 'edit'])->name('school-identity.edit');
        Route::put('/identitas-sekolah', [IdentitasSekolahController::class, 'update'])->name('school-identity.update');
    });

Route::middleware(['auth', 'peran:admin'])
    ->prefix('/portal/master-data')
    ->name('portal.master-data.')
    ->group(function () {
        Route::resource('levels', LevelController::class)->except('show');

        Route::prefix('pengguna/{peran}')
            ->whereIn('peran', ['guru', 'siswa'])
            ->controller(PenggunaController::class)
            ->group(function () {
                Route::get('/', 'index')->name('pengguna.index');
                Route::get('/create', 'create')->name('pengguna.create');
                Route::post('/', 'store')->name('pengguna.store');
                Route::get('/{user}/edit', 'edit')->whereNumber('user')->name('pengguna.edit');
                Route::put('/{user}', 'update')->whereNumber('user')->name('pengguna.update');
                Route::delete('/{user}', 'destroy')->whereNumber('user')->name('pengguna.destroy');
            });

        Route::prefix('import')
            ->name('import.')
            ->controller(MasterDataImportController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/template', 'template')->name('template');
                Route::post('/', 'store')->name('store');
            });

        Route::prefix('{dataset}')
            ->whereIn('dataset', ['kejuruan', 'kelas', 'mata-pelajaran', 'ruangan', 'sesi', 'jenis-ujian'])
            ->controller(MasterDataController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{record}/edit', 'edit')->whereNumber('record')->name('edit');
                Route::put('/{record}', 'update')->whereNumber('record')->name('update');
                Route::patch('/{record}', 'update')->whereNumber('record');
                Route::delete('/{record}', 'destroy')->whereNumber('record')->name('destroy');
            });
    });
