<?php

namespace Tests\Feature;

use App\Models\Kejuruan;
use App\Models\Kelas;
use App\Models\Level;
use App\Models\MataPelajaran;
use App\Models\Pengguna;
use App\Models\Ruangan;
use App\Models\SesiUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

class MasterDataImportTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    private Kelas $kelas;

    private SesiUjian $sesi;

    private Ruangan $ruangan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => 'Admin Import',
            'username' => 'admin-import',
            'password' => 'kata-sandi-rahasia',
            'level_akses' => 'Admin',
        ]);
        $level = Level::query()->create(['kode' => 'X', 'nama' => 'Kelas X']);
        $kejuruan = Kejuruan::query()->create(['kode' => 'TKJ', 'nama' => 'Teknik Komputer dan Jaringan']);
        $this->kelas = Kelas::query()->create([
            'kode' => 'X-TKJ-1',
            'nama' => 'X TKJ 1',
            'level_id' => $level->id,
            'kejuruan_id' => $kejuruan->id,
        ]);
        $this->sesi = SesiUjian::query()->create([
            'kode_sesi' => 'S1',
            'nama_sesi' => 'Sesi 1',
            'status_aktif' => true,
        ]);
        $this->ruangan = Ruangan::query()->create([
            'kode_ruang' => 'LAB-1',
            'nama_ruang' => 'Laboratorium 1',
            'kapasitas' => 30,
        ]);

        $this->actingAs($this->admin);
    }

    public function test_admin_can_download_template_and_import_all_three_sheets(): void
    {
        Storage::fake('public');
        $this->get(route('portal.master-data.import.index'))
            ->assertOk()
            ->assertSee('Data_Siswa')
            ->assertSee('Data_Guru')
            ->assertSee('Data_Pelajaran');

        $this->get(route('portal.master-data.import.template'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $file = $this->makeWorkbook([
            'Data_Siswa' => [
                ['no_peserta', 'nama', 'kelas', 'sesi', 'ruangan', 'username', 'password', 'id_server', 'status_aktif', 'password_tampil', 'foto'],
                ['YP-001', 'Siti Aminah', $this->kelas->kode, $this->sesi->kode_sesi, $this->ruangan->kode_ruang, '001234', 'kata-sandi-siswa', '', '', 'kata-sandi-siswa', 'SITI.png'],
                ['YP-002', 'Siswa Tanpa Foto', $this->kelas->kode, $this->sesi->kode_sesi, $this->ruangan->kode_ruang, 'siswa-tanpa-foto', 'kata-sandi-siswa', '', '', '', 'tidak-ada.png'],
            ],
            'Data_Guru' => [
                ['nip', 'nama', 'username', 'password', 'level_akses'],
                ['NIP-001', 'Budi Santoso', 'budi-guru', 'kata-sandi-guru', 'Guru'],
            ],
            'Data_Pelajaran' => [
                ['kode_mapel', 'nama_mapel'],
                ['MTK-01', 'Matematika'],
            ],
        ]);

        $photo = UploadedFile::fake()->image('siti.png');
        $path = tempnam(sys_get_temp_dir(), 'cbt-foto-');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            $zip->addFile($photo->getPathname(), 'Arsip Foto/Kelas X/siti.png');
            $zip->addFromString('Arsip Foto/desktop.ini', 'Metadata');
            $zip->addFile($photo->getPathname(), 'Arsip Foto/foto-lama.png');
            $zip->close();
            $photoZip = UploadedFile::fake()->createWithContent('foto.zip', file_get_contents($path));
        } finally {
            unlink($path);
        }
        $this->post(route('portal.master-data.import.store'), ['file' => $file, 'foto_zip' => $photoZip])
            ->assertRedirect(route('portal.master-data.import.index'))
            ->assertSessionHas('status', 'Impor berhasil: 2 siswa, 1 guru/admin, dan 1 mata pelajaran.');
        $this->assertDatabaseHas('pengguna', ['no_peserta' => 'YP-002', 'foto_path' => null, 'foto_nama_file' => 'tidak-ada.png']);

        $siswa = Pengguna::query()->where('username', '001234')->firstOrFail();
        $this->assertSame('siswa', $siswa->peran);
        $this->assertSame('Aktif', $siswa->status_aktif);
        $this->assertNull($siswa->id_server);
        $this->assertSame($this->kelas->level_id, $siswa->level_id);
        $this->assertSame($this->kelas->kejuruan_id, $siswa->kejuruan_id);
        $this->assertTrue(Hash::check('kata-sandi-siswa', $siswa->password));
        $this->assertSame('kata-sandi-siswa', $siswa->password_tampil);
        $this->assertNotSame('kata-sandi-siswa', $siswa->getRawOriginal('password_tampil'));
        Storage::disk('public')->assertExists($siswa->foto_path);
        $this->get(route('portal.print.login-cards', ['tampilkan' => 1]))
            ->assertOk()->assertSee('kata-sandi-siswa')->assertSee($siswa->foto_path);

        $guru = Pengguna::query()->where('username', 'budi-guru')->firstOrFail();
        $this->assertSame('guru', $guru->peran);
        $this->assertTrue(Hash::check('kata-sandi-guru', $guru->password));
        $this->assertDatabaseHas('mata_pelajaran', ['kode_mapel' => 'MTK-01', 'nama_mapel' => 'Matematika']);
    }

    public function test_zip_alone_connects_existing_students_and_keeps_photos_for_later_import(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $oldStudent = Pengguna::create(['peran' => 'siswa', 'no_peserta' => 'ZIP-EXISTING', 'nama' => 'Siswa Lama', 'username' => 'zip-existing', 'password' => 'password-peserta', 'foto_nama_file' => 'lama.png']);
        $photo = UploadedFile::fake()->image('foto.png');
        $path = tempnam(sys_get_temp_dir(), 'cbt-foto-');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            $zip->addFile($photo->getPathname(), 'foto/lama.png');
            $zip->addFile($photo->getPathname(), 'foto/baru.png');
            $zip->close();
            $file = UploadedFile::fake()->createWithContent('foto.zip', file_get_contents($path));
        } finally {
            unlink($path);
        }

        $this->post(route('portal.master-data.import.store'), ['foto_zip' => $file])
            ->assertSessionHas('status', 'ZIP foto berhasil diproses: 2 foto disimpan dan 1 foto siswa dipasang.');
        Storage::disk('public')->assertExists($oldStudent->fresh()->foto_path);
        $this->assertDatabaseCount('pengguna', 2);
        $workbook = $this->makeWorkbook([
            'Data_Siswa' => [
                ['no_peserta', 'nama', 'kelas', 'sesi', 'ruangan', 'username', 'password', 'foto'],
                ['ZIP-NEW', 'Siswa Baru', $this->kelas->kode, $this->sesi->kode_sesi, $this->ruangan->kode_ruang, 'zip-new', 'password-peserta', 'BARU.png'],
            ],
            'Data_Guru' => [['nip', 'nama', 'username', 'password', 'level_akses']],
            'Data_Pelajaran' => [['kode_mapel', 'nama_mapel']],
        ]);
        $this->post(route('portal.master-data.import.store'), ['file' => $workbook])->assertSessionHasNoErrors();
        $newStudent = Pengguna::query()->where('no_peserta', 'ZIP-NEW')->firstOrFail();
        Storage::disk('public')->assertExists($newStudent->foto_path);
    }

    public function test_reimport_updates_student_by_participant_number_and_skips_identical_rows(): void
    {
        $student = Pengguna::create(['peran' => 'siswa', 'no_peserta' => 'NIS-01', 'nama' => 'Siswa Lama', 'username' => 'siswa-lama', 'password' => 'password-peserta', 'foto_path' => 'foto-siswa/lama.png']);
        Pengguna::create(['peran' => 'guru', 'nama' => 'Guru Lama', 'username' => 'guru-lama', 'nip' => 'NIP-LAMA', 'password' => 'password-guru', 'level_akses' => 'Guru']);
        MataPelajaran::create(['kode_mapel' => 'MPL', 'nama_mapel' => 'Pelajaran Lama']);
        $file = fn () => $this->makeWorkbook([
            'Data_Siswa' => [
                ['no_peserta', 'nama', 'kelas', 'sesi', 'ruangan', 'username', 'password', 'Password Tampil', 'foto'],
                ['NIS-01', 'Siswa Diperbarui', $this->kelas->kode, $this->sesi->kode_sesi, $this->ruangan->kode_ruang, 'siswa-baru', '', 'password-peserta', 'baru.png'],
            ],
            'Data_Guru' => [['nip', 'nama', 'username', 'password', 'level_akses'], ['NIP-LAMA', 'Guru Lama', 'guru-lama', 'password-guru', 'Guru']],
            'Data_Pelajaran' => [['kode_mapel', 'nama_mapel'], ['MPL', 'Pelajaran Lama']],
        ]);
        $this->post(route('portal.master-data.import.store'), ['file' => $file()])
            ->assertSessionHas('status_siswa', 'Data Siswa: 0 baru, 1 diperbarui, 0 dilewati.');
        $student->refresh();
        $this->assertSame('siswa-baru', $student->username);
        $this->assertSame('foto-siswa/lama.png', $student->foto_path);
        $this->assertSame('baru.png', $student->foto_nama_file);
        $this->assertTrue(Hash::check('password-peserta', $student->password));
        $this->assertSame('password-peserta', $student->password_tampil);
        $this->get(route('portal.print.login-cards', ['tampilkan' => 1]))->assertOk()->assertSee('password-peserta');
        $this->post(route('portal.master-data.import.store'), ['file' => $file()])
            ->assertSessionHas('status_siswa', 'Data Siswa: 0 baru, 0 diperbarui, 1 dilewati.');
        $this->assertDatabaseCount('pengguna', 3);
    }

    public function test_invalid_row_cancels_the_entire_workbook_import(): void
    {
        $this->post(route('portal.master-data.import.store'), [
            'file' => $this->makeWorkbook([
                'Data_Siswa' => [
                    ['no_peserta', 'nama', 'kelas', 'sesi', 'ruangan', 'username', 'password', 'id_server', 'status_aktif'],
                    ['YP-002', 'Rina Putri', $this->kelas->kode, $this->sesi->kode_sesi, $this->ruangan->kode_ruang, 'shared-login', 'kata-sandi-siswa', '', ''],
                ],
                'Data_Guru' => [
                    ['nip', 'nama', 'username', 'password', 'level_akses'],
                    ['NIP-002', 'Dedi Guru', 'shared-login', 'kata-sandi-guru', 'Guru'],
                ],
                'Data_Pelajaran' => [
                    ['kode_mapel', 'nama_mapel'],
                    ['MTK-01', 'Matematika'],
                ],
            ]),
        ])->assertRedirect()
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('pengguna', ['no_peserta' => 'YP-002']);
        $this->assertDatabaseMissing('pengguna', ['nip' => 'NIP-002']);
        $this->assertDatabaseMissing('mata_pelajaran', ['kode_mapel' => 'MTK-01']);
    }

    public function test_workbook_must_contain_all_required_sheet_names(): void
    {
        $this->post(route('portal.master-data.import.store'), [
            'file' => $this->makeWorkbook([
                'Siswa' => [['no_peserta', 'nama']],
                'Data_Guru' => [['nip', 'nama', 'username', 'password', 'level_akses']],
                'Data_Pelajaran' => [['kode_mapel', 'nama_mapel']],
            ]),
        ])->assertRedirect()
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('pengguna', 1);
    }

    public function test_non_admin_cannot_open_or_download_master_import(): void
    {
        $guru = Pengguna::query()->create([
            'peran' => 'guru',
            'nama' => 'Guru Biasa',
            'username' => 'guru-import',
            'password' => 'kata-sandi-guru',
            'nip' => 'NIP-GURU',
            'level_akses' => 'Guru',
        ]);
        $this->actingAs($guru);

        $this->get(route('portal.master-data.import.index'))->assertForbidden();
        $this->get(route('portal.master-data.import.template'))->assertForbidden();
    }

    private function makeWorkbook(array $sheets): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $firstSheet = true;

        foreach ($sheets as $name => $rows) {
            $sheet = $firstSheet ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $firstSheet = false;
            $sheet->setTitle($name);
            $sheet->fromArray($rows, null, 'A1');
        }

        $path = tempnam(sys_get_temp_dir(), 'cbt-master-import-');

        try {
            (new Xlsx($spreadsheet))->save($path);
            $contents = file_get_contents($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }

        return UploadedFile::fake()->createWithContent('data-master.xlsx', $contents);
    }
}
