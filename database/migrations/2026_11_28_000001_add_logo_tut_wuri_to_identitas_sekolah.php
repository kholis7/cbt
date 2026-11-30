<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identitas_sekolah', fn (Blueprint $table) => $table->string('logo_tut_wuri_path')->nullable());
    }

    public function down(): void
    {
        Schema::table('identitas_sekolah', fn (Blueprint $table) => $table->dropColumn('logo_tut_wuri_path'));
    }
};
