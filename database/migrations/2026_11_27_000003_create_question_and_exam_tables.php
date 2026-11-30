<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_soal', function (Blueprint $table) {
            $table->id();
            $table->string('kode_bank')->unique();
            $table->foreignId('mapel_id')->constrained('mata_pelajaran')->restrictOnDelete();
            $table->foreignId('guru_id')->constrained('pengguna')->restrictOnDelete();
            $table->unsignedTinyInteger('opsi_pg')->default(4);
            $table->boolean('status_aktif')->default(true);
            $table->json('komposisi_json')->nullable();
            $table->timestamps();

            $table->index(['guru_id', 'status_aktif']);
            $table->index(['mapel_id', 'status_aktif']);
        });

        Schema::create('bank_soal_kejuruan', function (Blueprint $table) {
            $table->foreignId('bank_soal_id')->constrained('bank_soal')->cascadeOnDelete();
            $table->foreignId('kejuruan_id')->constrained('kejuruan')->cascadeOnDelete();
            $table->primary(['bank_soal_id', 'kejuruan_id']);
            $table->index('kejuruan_id');
        });

        Schema::create('bank_soal_kelas', function (Blueprint $table) {
            $table->foreignId('bank_soal_id')->constrained('bank_soal')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $table->primary(['bank_soal_id', 'kelas_id']);
            $table->index('kelas_id');
        });

        Schema::create('butir_soal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_soal_id')->constrained('bank_soal')->cascadeOnDelete();
            $table->enum('tipe_soal', [
                'PG',
                'PG_KOMPLEKS',
                'BENAR_SALAH',
                'MENJODOHKAN',
                'ISIAN_SINGKAT',
                'ESAI',
            ]);
            $table->longText('pertanyaan_html');
            $table->string('gambar_soal_path')->nullable();
            $table->json('opsi_json')->nullable();
            $table->json('kunci_jawaban_json')->nullable();
            $table->longText('rubrik_esai')->nullable();
            $table->decimal('bobot_poin', 8, 2)->default(1);
            $table->timestamps();

            $table->index(['bank_soal_id', 'tipe_soal']);
        });

        Schema::create('file_pendukung', function (Blueprint $table) {
            $table->id();
            $table->string('nama_file');
            $table->string('path_file');
            $table->string('tipe_file');
            $table->unsignedInteger('ukuran_kb');
            $table->string('kode_bank');
            $table->timestamps();

            $table->foreign('kode_bank')
                ->references('kode_bank')
                ->on('bank_soal')
                ->cascadeOnDelete();
            $table->index('kode_bank');
        });

        Schema::create('jadwal_ujian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_soal_id')->constrained('bank_soal')->restrictOnDelete();
            $table->foreignId('jenis_ujian_id')->constrained('jenis_ujian')->restrictOnDelete();
            $table->foreignId('sesi_id')->constrained('sesi_ujian')->restrictOnDelete();
            $table->foreignId('pengawas_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->dateTime('waktu_mulai');
            $table->dateTime('waktu_selesai');
            $table->unsignedSmallInteger('lama_menit');
            $table->unsignedSmallInteger('minimal_selesai_menit')->default(0);
            $table->unsignedSmallInteger('batas_pelanggaran_detik')->default(10);
            $table->decimal('kkm', 5, 2)->default(0);
            $table->boolean('acak_soal')->default(false);
            $table->boolean('acak_opsi')->default(false);
            $table->boolean('pakai_token')->default(false);
            $table->boolean('tampil_hasil')->default(false);
            $table->boolean('izinkan_reset_login')->default(false);
            $table->boolean('ulang_kkm')->default(false);
            $table->boolean('status_aktif')->default(false);
            $table->timestamps();

            $table->index(['status_aktif', 'waktu_mulai', 'waktu_selesai']);
        });

        Schema::create('ujian_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_id')->constrained('jadwal_ujian')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('pengguna')->restrictOnDelete();
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $table->enum('status', ['Mengerjakan', 'Terkunci', 'Selesai'])->default('Mengerjakan');
            $table->unsignedSmallInteger('jumlah_pelanggaran')->default(0);
            $table->unsignedSmallInteger('jumlah_benar')->default(0);
            $table->unsignedSmallInteger('jumlah_salah')->default(0);
            $table->decimal('nilai_otomatis', 6, 2)->nullable();
            $table->decimal('nilai_esai', 6, 2)->nullable();
            $table->decimal('nilai_akhir', 6, 2)->nullable();
            $table->dateTime('heartbeat_terakhir')->nullable();
            $table->timestamps();

            $table->unique(['jadwal_id', 'siswa_id']);
            $table->index(['jadwal_id', 'status']);
            $table->index(['siswa_id', 'status']);
        });

        Schema::create('jawaban_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_peserta_id')->constrained('ujian_peserta')->cascadeOnDelete();
            $table->foreignId('butir_soal_id')->constrained('butir_soal')->restrictOnDelete();
            $table->json('jawaban_json');
            $table->boolean('is_ragu')->default(false);
            $table->boolean('is_benar')->nullable();
            $table->decimal('skor_esai', 8, 2)->nullable();
            $table->text('catatan_guru')->nullable();
            $table->timestamps();

            $table->unique(['ujian_peserta_id', 'butir_soal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jawaban_peserta');
        Schema::dropIfExists('ujian_peserta');
        Schema::dropIfExists('jadwal_ujian');
        Schema::dropIfExists('file_pendukung');
        Schema::dropIfExists('butir_soal');
        Schema::dropIfExists('bank_soal_kelas');
        Schema::dropIfExists('bank_soal_kejuruan');
        Schema::dropIfExists('bank_soal');
    }
};
