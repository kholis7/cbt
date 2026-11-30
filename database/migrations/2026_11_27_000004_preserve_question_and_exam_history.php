<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('butir_soal', function (Blueprint $table) {
            $table->dropForeign(['bank_soal_id']);
            $table->foreign('bank_soal_id')
                ->references('id')
                ->on('bank_soal')
                ->restrictOnDelete();
        });

        Schema::table('file_pendukung', function (Blueprint $table) {
            $table->dropForeign(['kode_bank']);
            $table->foreign('kode_bank')
                ->references('kode_bank')
                ->on('bank_soal')
                ->restrictOnDelete();
        });

        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropForeign(['jadwal_id']);
            $table->foreign('jadwal_id')
                ->references('id')
                ->on('jadwal_ujian')
                ->restrictOnDelete();
        });

        Schema::table('jawaban_peserta', function (Blueprint $table) {
            $table->dropForeign(['ujian_peserta_id']);
            $table->foreign('ujian_peserta_id')
                ->references('id')
                ->on('ujian_peserta')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('jawaban_peserta', function (Blueprint $table) {
            $table->dropForeign(['ujian_peserta_id']);
            $table->foreign('ujian_peserta_id')
                ->references('id')
                ->on('ujian_peserta')
                ->cascadeOnDelete();
        });

        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropForeign(['jadwal_id']);
            $table->foreign('jadwal_id')
                ->references('id')
                ->on('jadwal_ujian')
                ->cascadeOnDelete();
        });

        Schema::table('file_pendukung', function (Blueprint $table) {
            $table->dropForeign(['kode_bank']);
            $table->foreign('kode_bank')
                ->references('kode_bank')
                ->on('bank_soal')
                ->cascadeOnDelete();
        });

        Schema::table('butir_soal', function (Blueprint $table) {
            $table->dropForeign(['bank_soal_id']);
            $table->foreign('bank_soal_id')
                ->references('id')
                ->on('bank_soal')
                ->cascadeOnDelete();
        });
    }
};
