<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengumuman', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->longText('isi');
            $table->enum('prioritas', ['Penting', 'Info'])->default('Info');
            $table->foreignId('penulis_id')->constrained('pengguna')->restrictOnDelete();
            $table->timestamps();
            $table->index(['prioritas', 'created_at']);
        });

        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->id();
            $table->string('aktor');
            $table->text('aksi');
            $table->enum('tipe', ['info', 'success', 'warning', 'danger'])->default('info');
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_aktivitas');
        Schema::dropIfExists('pengumuman');
    }
};
