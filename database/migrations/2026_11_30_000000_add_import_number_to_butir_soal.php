<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('butir_soal', function (Blueprint $table) {
            $table->unsignedInteger('nomor_impor')->nullable();
            $table->unique(['bank_soal_id', 'tipe_soal', 'nomor_impor'], 'butir_soal_import_unique');
        });
    }

    public function down(): void
    {
        Schema::table('butir_soal', function (Blueprint $table) {
            $table->dropUnique('butir_soal_import_unique');
            $table->dropColumn('nomor_impor');
        });
    }
};
