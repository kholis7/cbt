<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::table('pengaturan_sistem')->insertOrIgnore([
            'id' => 1,
            'batas_fokus_detik' => 10,
            'durasi_token_menit' => 15,
            'maks_gagal_login' => 5,
            'provider_ai' => 'Gemini 2.5 Pro',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
