<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\ButirSoal;
use App\Models\FilePendukung;
use App\Models\JadwalUjian;
use App\Models\JawabanPeserta;
use App\Models\JenisUjian;
use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\SesiUjian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class BankSoalSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_question_and_exam_models_use_explicit_relations_and_json_casts(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Soal',
            'username' => 'guru-soal',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-SOAL',
            'level_akses' => 'Guru',
        ]);
        $siswa = Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa Ujian',
            'username' => 'siswa-ujian',
            'password' => 'kata-sandi-siswa',
            'no_peserta' => 'YP-SOAL-001',
        ]);
        $mapel = MataPelajaran::query()->create([
            'kode_mapel' => 'MTK-SOAL',
            'nama_mapel' => 'Matematika',
        ]);
        $level = Level::query()->create(['kode' => 'XI', 'nama' => 'Kelas XI']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ-SOAL', 'nama' => 'Teknik Komputer dan Jaringan']);
        $kelas = Kelas::query()->create([
            'kode' => 'XI-TKJ-SOAL',
            'nama' => 'XI TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-SOAL',
            'nama_sesi' => 'Sesi Soal',
            'status_aktif' => true,
        ]);
        $jenisUjian = JenisUjian::query()->create([
            'kode' => 'PTS-SOAL',
            'nama' => 'PTS',
            'status_aktif' => true,
        ]);

        $bankSoal = BankSoal::query()->create([
            'kode_bank' => 'BANK-SOAL-001',
            'mapel_id' => $mapel->id,
            'guru_id' => $guru->id,
            'opsi_pg' => 5,
            'status_aktif' => true,
            'komposisi_json' => ['PG' => ['dibuat' => 10, 'tampil' => 5, 'bobot' => 60]],
        ]);
        $bankSoal->kejuruan()->attach($kejuruan->id);
        $bankSoal->kelas()->attach($kelas->id);

        $butirSoal = ButirSoal::query()->create([
            'bank_soal_id' => $bankSoal->id,
            'tipe_soal' => 'PG',
            'pertanyaan_html' => '<p>Berapa 2 + 2?</p>',
            'opsi_json' => ['A' => '3', 'B' => '4'],
            'kunci_jawaban_json' => ['B'],
            'bobot_poin' => 2.5,
        ]);
        $file = FilePendukung::query()->create([
            'nama_file' => 'materi.pdf',
            'path_file' => 'bank-soal/materi.pdf',
            'tipe_file' => 'application/pdf',
            'ukuran_kb' => 120,
            'kode_bank' => $bankSoal->kode_bank,
        ]);
        $jadwal = JadwalUjian::query()->create([
            'bank_soal_id' => $bankSoal->id,
            'jenis_ujian_id' => $jenisUjian->id,
            'sesi_id' => $sesi->id,
            'pengawas_id' => $guru->id,
            'waktu_mulai' => '2026-12-01 08:00:00',
            'waktu_selesai' => '2026-12-01 10:00:00',
            'lama_menit' => 1,
            'kkm' => 75,
            'status_aktif' => true,
        ]);
        $ujianPeserta = UjianPeserta::query()->create([
            'jadwal_id' => $jadwal->id,
            'siswa_id' => $siswa->id,
            'status' => 'Mengerjakan',
        ]);
        $jawaban = JawabanPeserta::query()->create([
            'ujian_peserta_id' => $ujianPeserta->id,
            'butir_soal_id' => $butirSoal->id,
            'jawaban_json' => ['pilihan' => 'B'],
            'is_benar' => true,
            'is_ragu' => false,
        ]);

        $bankSoal->load(['mataPelajaran', 'guru', 'kejuruan', 'kelas', 'butirSoal', 'filePendukung', 'jadwalUjian']);
        $this->assertSame($mapel->id, $bankSoal->mataPelajaran->id);
        $this->assertSame($guru->id, $bankSoal->guru->id);
        $this->assertTrue($bankSoal->kejuruan->contains($kejuruan));
        $this->assertTrue($bankSoal->kelas->contains($kelas));
        $this->assertSame($butirSoal->id, $bankSoal->butirSoal->first()->id);
        $this->assertSame($file->id, $bankSoal->filePendukung->first()->id);
        $this->assertSame($jadwal->id, $bankSoal->jadwalUjian->first()->id);
        $this->assertIsArray($bankSoal->komposisi_json);
        $this->assertIsArray($butirSoal->opsi_json);
        $this->assertIsArray($jawaban->jawaban_json);
        $this->assertTrue($jawaban->is_benar);
        $this->assertSame($siswa->id, $ujianPeserta->siswa->id);
        $this->assertSame($guru->id, $jadwal->pengawas->id);
        $this->assertSame($jadwal->id, $sesi->jadwalUjian->first()->id);
        $this->assertSame(120, $jadwal->lama_menit);

        $admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Schema',
            'username' => 'admin-schema',
            'password' => 'kata-sandi-admin',
            'level_akses' => 'Admin',
        ]);
        $this->actingAs($admin);
        $this->delete(route('portal.master-data.destroy', ['dataset' => 'mata-pelajaran', 'record' => $mapel->id]))
            ->assertSessionHasErrors('hapus');
        $this->delete(route('portal.master-data.destroy', ['dataset' => 'kelas', 'record' => $kelas->id]))
            ->assertSessionHasErrors('hapus');
        $this->delete(route('portal.master-data.destroy', ['dataset' => 'sesi', 'record' => $sesi->id]))
            ->assertSessionHasErrors('hapus');
        $this->delete(route('portal.master-data.destroy', ['dataset' => 'jenis-ujian', 'record' => $jenisUjian->id]))
            ->assertSessionHasErrors('hapus');

        try {
            $jadwal->delete();
            $this->fail('A schedule with a participant history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('ujian_peserta', ['id' => $ujianPeserta->id]);
        }

        try {
            $ujianPeserta->delete();
            $this->fail('A participant with saved answers must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('jawaban_peserta', ['id' => $jawaban->id]);
        }

        $jawaban->delete();
        $ujianPeserta->delete();
        $this->assertDatabaseHas('jadwal_ujian', ['id' => $jadwal->id]);
        $this->assertDatabaseMissing('jawaban_peserta', ['id' => $jawaban->id]);
        $this->assertDatabaseHas('butir_soal', ['id' => $butirSoal->id]);
    }

    public function test_teacher_with_existing_question_bank_is_protected_from_deletion(): void
    {
        $this->withoutVite();
        $admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Bank',
            'username' => 'admin-bank',
            'password' => 'kata-sandi-admin',
            'level_akses' => 'Admin',
        ]);
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Bank',
            'username' => 'guru-bank',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-BANK',
            'level_akses' => 'Guru',
        ]);
        $mapel = MataPelajaran::query()->create(['kode_mapel' => 'MAP-BANK', 'nama_mapel' => 'Mapel Bank']);
        BankSoal::query()->create([
            'kode_bank' => 'BANK-TERIKAT',
            'mapel_id' => $mapel->id,
            'guru_id' => $guru->id,
        ]);

        $this->actingAs($admin)
            ->from(route('portal.master-data.pengguna.index', ['peran' => 'guru']))
            ->delete(route('portal.master-data.pengguna.destroy', ['peran' => 'guru', 'user' => $guru->id]))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('pengguna', ['id' => $guru->id]);
        $this->assertDatabaseHas('bank_soal', ['kode_bank' => 'BANK-TERIKAT']);
        $this->assertDatabaseMissing('log_aktivitas', ['aksi' => 'Menghapus data guru/admin Guru Bank']);
    }

    public function test_student_with_exam_history_can_be_deleted_after_confirmation(): void
    {
        $this->withoutVite();
        $admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Ujian',
            'username' => 'admin-ujian-history',
            'password' => 'kata-sandi-admin',
            'level_akses' => 'Admin',
        ]);
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Ujian',
            'username' => 'guru-ujian-history',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-UJIAN-HISTORY',
            'level_akses' => 'Guru',
        ]);
        $siswa = Pengguna::query()->create([
            'peran' => 'siswa',
            'nama' => 'Siswa Ujian',
            'username' => 'siswa-ujian-history',
            'password' => 'kata-sandi-siswa',
            'no_peserta' => 'YP-UJIAN-HISTORY',
        ]);
        $mapel = MataPelajaran::query()->create(['kode_mapel' => 'MAP-UJIAN-HISTORY', 'nama_mapel' => 'Mapel Ujian']);
        $bankSoal = BankSoal::query()->create([
            'kode_bank' => 'BANK-UJIAN-HISTORY',
            'mapel_id' => $mapel->id,
            'guru_id' => $guru->id,
        ]);
        $jenisUjian = JenisUjian::query()->create([
            'kode' => 'JENIS-UJIAN-HISTORY',
            'nama' => 'Ujian Riwayat',
        ]);
        $sesi = SesiUjian::query()->create([
            'kode_sesi' => 'SESI-UJIAN-HISTORY',
            'nama_sesi' => 'Sesi Ujian',
        ]);
        $jadwal = JadwalUjian::query()->create([
            'bank_soal_id' => $bankSoal->id,
            'jenis_ujian_id' => $jenisUjian->id,
            'sesi_id' => $sesi->id,
            'waktu_mulai' => '2026-12-01 08:00:00',
            'waktu_selesai' => '2026-12-01 09:00:00',
            'lama_menit' => 60,
        ]);
        UjianPeserta::query()->create([
            'jadwal_id' => $jadwal->id,
            'siswa_id' => $siswa->id,
            'status' => 'Selesai',
        ]);

        $this->actingAs($admin)
            ->from(route('portal.master-data.pengguna.index', ['peran' => 'siswa']))
            ->delete(route('portal.master-data.pengguna.destroy', ['peran' => 'siswa', 'user' => $siswa->id]))
            ->assertSessionHasErrors('hapus');

        $this->assertDatabaseHas('pengguna', ['id' => $siswa->id]);
        $this->delete(route('portal.master-data.pengguna.destroy', ['peran' => 'siswa', 'user' => $siswa->id]), ['hapus_riwayat' => 1])
            ->assertRedirect(route('portal.master-data.pengguna.index', ['peran' => 'siswa']));
        $this->assertDatabaseMissing('pengguna', ['id' => $siswa->id]);
        $this->assertDatabaseMissing('ujian_peserta', ['siswa_id' => $siswa->id]);
        $this->assertDatabaseHas('jadwal_ujian', ['id' => $jadwal->id]);
    }
}
