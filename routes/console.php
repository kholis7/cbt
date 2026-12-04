<?php

use App\Models\UjianPeserta;
use App\Services\PenilaianService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ujian:selesaikan-kedaluwarsa', function (PenilaianService $grading) {
    $count = $grading->finishPending(UjianPeserta::query());
    $this->info("{$count} pengerjaan kedaluwarsa diselesaikan.");
})->purpose('Mengumpulkan ujian yang waktunya telah habis');

Schedule::command('ujian:selesaikan-kedaluwarsa')->everyMinute()->withoutOverlapping();
