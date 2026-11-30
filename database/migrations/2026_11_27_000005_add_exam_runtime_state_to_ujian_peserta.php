<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->json('soal_terpilih_json')->nullable();
            $table->timestamp('fokus_hilang_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropColumn(['soal_terpilih_json', 'fokus_hilang_pada']);
        });
    }
};
