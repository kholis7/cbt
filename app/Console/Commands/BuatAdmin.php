<?php

namespace App\Console\Commands;

use App\Models\Pengguna;
use Illuminate\Console\Command;

class BuatAdmin extends Command
{
    protected $signature = 'cbt:buat-admin {nama : Nama administrator} {username : Username administrator}';

    protected $description = 'Membuat akun administrator awal CBT';

    public function handle(): int
    {
        $username = trim($this->argument('username'));

        if ($username === '') {
            $this->components->error('Username tidak boleh kosong.');

            return self::FAILURE;
        }

        if (Pengguna::query()->where('username', $username)->exists()) {
            $this->components->error('Username tersebut sudah digunakan.');

            return self::FAILURE;
        }

        $password = $this->secret('Kata sandi (minimal 8 karakter)');
        $confirmation = $this->secret('Ulangi kata sandi');

        if (! is_string($password) || mb_strlen($password) < 8 || $password !== $confirmation) {
            $this->components->error('Kata sandi harus minimal 8 karakter dan kedua input harus sama.');

            return self::FAILURE;
        }

        Pengguna::query()->create([
            'peran' => 'admin',
            'nama' => trim($this->argument('nama')),
            'username' => $username,
            'password' => $password,
            'status_aktif' => 'Aktif',
            'level_akses' => 'Admin',
        ]);

        $this->components->info('Akun administrator berhasil dibuat.');

        return self::SUCCESS;
    }
}
