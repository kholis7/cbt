<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;

class StudentExamHistory
{
    // The caller locks the selected student accounts and owns the transaction.
    public static function deleteFor(Collection $studentIds): int
    {
        return self::deleteAttempts(DB::table('ujian_peserta')->whereIntegerInRaw('siswa_id', $studentIds));
    }

    // The caller locks the selected schedules and owns the transaction.
    public static function deleteForSchedules(Collection $scheduleIds): int
    {
        return self::deleteAttempts(DB::table('ujian_peserta')->whereIntegerInRaw('jadwal_id', $scheduleIds));
    }

    private static function deleteAttempts(Builder $attempts): int
    {
        DB::table('jawaban_peserta')->whereIn('ujian_peserta_id', (clone $attempts)->select('id'))->delete();

        return $attempts->delete();
    }
}
