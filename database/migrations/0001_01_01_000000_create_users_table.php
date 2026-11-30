<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pengguna', function (Blueprint $table) {
            $table->id();
            $table->enum('peran', ['admin', 'guru', 'siswa']);
            $table->string('nama');
            $table->string('username')->unique();
            $table->string('password');
            $table->enum('status_aktif', ['Aktif', 'Tidak Aktif'])->default('Aktif');
            $table->unsignedSmallInteger('gagal_login')->default(0);
            $table->timestamp('terkunci_sampai')->nullable();
            $table->string('nip')->nullable()->unique();
            $table->enum('level_akses', ['Admin', 'Guru'])->nullable();
            $table->string('no_peserta')->nullable()->unique();
            $table->unsignedBigInteger('level_id')->nullable();
            $table->unsignedBigInteger('kelas_id')->nullable();
            $table->unsignedBigInteger('kejuruan_id')->nullable();
            $table->unsignedBigInteger('sesi_id')->nullable();
            $table->unsignedBigInteger('ruangan_id')->nullable();
            $table->string('id_server')->nullable();
            $table->string('foto_path')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengguna');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
