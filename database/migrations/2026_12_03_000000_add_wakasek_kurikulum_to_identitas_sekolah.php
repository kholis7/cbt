<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identitas_sekolah', function (Blueprint $table) {
            $table->foreignId('wakasek_kurikulum_id')->nullable()->constrained('pengguna')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('identitas_sekolah', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wakasek_kurikulum_id');
        });
    }
};
