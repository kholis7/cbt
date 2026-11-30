<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jenis_ujian', function (Blueprint $table) {
            $table->unsignedTinyInteger('status_aktif_unik')
                ->nullable()
                ->virtualAs('CASE WHEN status_aktif = 1 THEN 1 ELSE NULL END');
            $table->unique('status_aktif_unik');
        });
    }

    public function down(): void
    {
        Schema::table('jenis_ujian', function (Blueprint $table) {
            $table->dropUnique(['status_aktif_unik']);
            $table->dropColumn('status_aktif_unik');
        });
    }
};
