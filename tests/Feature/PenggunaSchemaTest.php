<?php

namespace Tests\Feature;

use App\Models\IdentitasSekolah;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PenggunaSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_teacher_and_admin_can_replace_a_previous_device_login(): void
    {
        foreach (['guru', 'admin'] as $role) {
            $user = Pengguna::create([
                'nama' => 'Akun '.$role,
                'username' => 'pindah-'.$role,
                'password' => 'kata-sandi-uji',
                'peran' => $role,
            ]);
            $credentials = ['username' => $user->username, 'password' => 'kata-sandi-uji'];

            $this->post(route('login.store'), $credentials)->assertRedirect(route('portal.home'));
            $oldToken = $user->fresh()->active_login_token;
            $this->assertNotNull($oldToken);
            $guardKey = auth()->guard('web')->getName();

            session()->flush();
            auth()->forgetGuards();
            $this->post(route('login.store'), $credentials)->assertRedirect(route('portal.home'));
            $newToken = $user->fresh()->active_login_token;
            $this->assertNotNull($newToken);
            $this->assertNotSame($oldToken, $newToken);

            auth()->forgetGuards();
            $this->withSession([$guardKey => $user->id, 'active_login_token' => $oldToken])
                ->getJson(route('portal.profile'))->assertUnauthorized();
            $this->assertSame($newToken, $user->fresh()->active_login_token);

            auth()->forgetGuards();
            $this->withSession([$guardKey => $user->id, 'active_login_token' => $newToken])
                ->get(route('portal.profile'))->assertOk();
            $this->post(route('logout'))->assertRedirect(route('login'));
            auth()->forgetGuards();
        }
    }

    public function test_login_page_is_available_to_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke Portal CBT')
            ->assertSee('text-center uppercase', false)
            ->assertSee('SMKS YAPIIM INDRAMAYU')
            ->assertSee('Logo sekolah default')
            ->assertSee('Token ujian dan terjadwal')
            ->assertDontSee('SISTEM UJIAN BERBASIS KOMPUTER')
            ->assertDontSee('Token ujian global dan terjadwal');
    }

    public function test_login_page_uses_school_identity_name_and_logo_when_available(): void
    {
        $logoPath = 'identitas-sekolah/logo/logo-login.png';
        IdentitasSekolah::query()->create([
            'nama_sekolah' => 'SMK Uji Identitas',
            'logo_path' => $logoPath,
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk | SMK Uji Identitas')
            ->assertSee('Logo SMK Uji Identitas')
            ->assertSee('src="'.asset('storage/'.$logoPath).'"', false)
            ->assertSee('SMK Uji Identitas')
            ->assertDontSee('Logo sekolah default');
    }

    public function test_pengguna_model_uses_the_indonesian_table_and_hashes_passwords(): void
    {
        $pengguna = Pengguna::create([
            'peran' => 'siswa',
            'nama' => 'Siswa Uji',
            'username' => 'siswa-uji',
            'password' => 'kata-sandi-rahasia',
        ]);

        $this->assertSame('pengguna', $pengguna->getTable());
        $this->assertTrue(Hash::check('kata-sandi-rahasia', $pengguna->password));
        $this->assertDatabaseHas('pengguna', [
            'id' => $pengguna->id,
            'username' => 'siswa-uji',
            'peran' => 'siswa',
        ]);
    }

    public function test_active_user_can_log_in_using_their_participant_number(): void
    {
        $pengguna = Pengguna::create([
            'peran' => 'siswa',
            'nama' => 'Siswa Uji',
            'username' => 'akun-siswa',
            'no_peserta' => 'YP-001',
            'password' => 'kata-sandi-rahasia',
        ]);

        $response = $this->post('/login', [
            'username' => 'YP-001',
            'password' => 'kata-sandi-rahasia',
        ]);

        $response->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($pengguna);
    }

    public function test_failed_login_attempts_lock_the_account_until_the_lock_expires(): void
    {
        DB::table('pengaturan_sistem')->insert([
            'batas_fokus_detik' => 10,
            'durasi_token_menit' => 15,
            'maks_gagal_login' => 2,
            'provider_ai' => 'Gemini 2.5 Pro',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pengguna = Pengguna::create([
            'peran' => 'guru',
            'nama' => 'Guru Uji',
            'username' => 'guru-uji',
            'password' => 'kata-sandi-rahasia',
        ]);

        $credentials = [
            'username' => 'guru-uji',
            'password' => 'salah',
        ];

        $this->post('/login', $credentials)->assertSessionHasErrors('username');
        $this->post('/login', $credentials)->assertSessionHasErrors('username');

        $this->assertTrue($pengguna->fresh()->terkunci_sampai->isFuture());
        $this->post('/login', [
            'username' => 'guru-uji',
            'password' => 'kata-sandi-rahasia',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();

        Carbon::setTestNow(now()->addSeconds(61));
        try {
            $this->post('/login', [
                'username' => 'guru-uji',
                'password' => 'kata-sandi-rahasia',
            ])->assertRedirect(route('portal.home'));
            $this->assertAuthenticatedAs($pengguna);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_setup_command_creates_a_hashed_admin_account(): void
    {
        $this->artisan('cbt:buat-admin', [
            'nama' => 'Administrator Uji',
            'username' => 'admin-uji',
        ])
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'kata-sandi-rahasia')
            ->expectsQuestion('Ulangi kata sandi', 'kata-sandi-rahasia')
            ->assertExitCode(0);

        $pengguna = Pengguna::query()->where('username', 'admin-uji')->firstOrFail();

        $this->assertSame('admin', $pengguna->peran);
        $this->assertTrue(Hash::check('kata-sandi-rahasia', $pengguna->password));
    }
}
