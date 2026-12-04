<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            $table->unsignedTinyInteger('denah_kolom')->default(6);
            $table->unsignedTinyInteger('denah_baris')->default(6);
        });
    }

    public function down(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            $table->dropColumn(['denah_kolom', 'denah_baris']);
        });
    }
};
