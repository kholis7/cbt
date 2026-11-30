<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identitas_sekolah', function (Blueprint $table) {
            $table->id();
            $table->string('nama_sekolah');
            $table->string('npsn', 20)->nullable();
            $table->text('alamat')->nullable();
            $table->string('kota')->nullable();
            $table->string('email')->nullable();
            $table->string('tahun_ajaran', 20)->nullable();
            $table->enum('semester', ['Ganjil', 'Genap'])->nullable();
            $table->string('nama_kepsek')->nullable();
            $table->string('nip_kepsek')->nullable();
            $table->string('nama_proktor')->nullable();
            $table->string('id_server')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('ttd_kepsek_path')->nullable();
            $table->timestamps();
        });

        Schema::create('pengaturan_sistem', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('batas_fokus_detik')->default(10);
            $table->unsignedSmallInteger('durasi_token_menit')->default(15);
            $table->unsignedSmallInteger('maks_gagal_login')->default(5);
            $table->string('provider_ai')->default('Gemini 2.5 Pro');
            $table->timestamps();
        });

        Schema::create('token_ujian', function (Blueprint $table) {
            $table->id();
            $table->string('kode_token', 32)->unique();
            $table->timestamp('berlaku_sampai');
            $table->timestamps();
        });

        Schema::create('level', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 10)->unique();
            $table->string('nama');
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('mata_pelajaran', function (Blueprint $table) {
            $table->id();
            $table->string('kode_mapel', 30)->unique();
            $table->string('nama_mapel');
            $table->timestamps();
        });

        Schema::create('ruangan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_ruang', 30)->unique();
            $table->string('nama_ruang');
            $table->unsignedSmallInteger('kapasitas');
            $table->string('lokasi')->nullable();
            $table->timestamps();
        });

        Schema::create('sesi_ujian', function (Blueprint $table) {
            $table->id();
            $table->string('kode_sesi', 30)->unique();
            $table->string('nama_sesi');
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('kejuruan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama');
            $table->foreignId('kaprog_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('kelas', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama');
            $table->foreignId('level_id')->constrained('level')->restrictOnDelete();
            $table->foreignId('kejuruan_id')->constrained('kejuruan')->restrictOnDelete();
            $table->foreignId('wali_kelas_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('pengguna', function (Blueprint $table) {
            $table->foreign('level_id')->references('id')->on('level')->nullOnDelete();
            $table->foreign('kelas_id')->references('id')->on('kelas')->nullOnDelete();
            $table->foreign('kejuruan_id')->references('id')->on('kejuruan')->nullOnDelete();
            $table->foreign('sesi_id')->references('id')->on('sesi_ujian')->nullOnDelete();
            $table->foreign('ruangan_id')->references('id')->on('ruangan')->nullOnDelete();
        });

        Schema::create('jenis_ujian', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama');
            $table->text('keterangan')->nullable();
            $table->boolean('status_aktif')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_ujian');

        Schema::table('pengguna', function (Blueprint $table) {
            $table->dropForeign(['level_id']);
            $table->dropForeign(['kelas_id']);
            $table->dropForeign(['kejuruan_id']);
            $table->dropForeign(['sesi_id']);
            $table->dropForeign(['ruangan_id']);
        });

        Schema::dropIfExists('kelas');
        Schema::dropIfExists('kejuruan');
        Schema::dropIfExists('sesi_ujian');
        Schema::dropIfExists('ruangan');
        Schema::dropIfExists('mata_pelajaran');
        Schema::dropIfExists('level');
        Schema::dropIfExists('token_ujian');
        Schema::dropIfExists('pengaturan_sistem');
        Schema::dropIfExists('identitas_sekolah');
    }
};
