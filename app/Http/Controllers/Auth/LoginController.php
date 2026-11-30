<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\IdentitasSekolah;
use App\Models\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('portal.home');
        }

        return view('auth.login', [
            'identitasSekolah' => IdentitasSekolah::query()->first(['nama_sekolah', 'logo_path']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $username = Str::lower(trim($credentials['username']));
        $maxFailures = (int) (DB::table('pengaturan_sistem')->value('maks_gagal_login') ?? 5);
        $unknownUserKey = 'login:'.hash('sha256', $username.'|'.$request->ip());

        $result = DB::transaction(function () use ($credentials, $username, $maxFailures): array {
            $pengguna = Pengguna::query()
                ->where(function ($query) use ($username) {
                    $query->whereRaw('LOWER(username) = ?', [$username])
                        ->orWhereRaw('LOWER(nip) = ?', [$username])
                        ->orWhereRaw('LOWER(no_peserta) = ?', [$username]);
                })
                ->orderByRaw('CASE WHEN LOWER(username) = ? THEN 0 WHEN LOWER(nip) = ? THEN 1 ELSE 2 END', [
                    $username,
                    $username,
                ])
                ->lockForUpdate()
                ->first();

            if (! $pengguna) {
                return ['status' => 'unknown'];
            }

            if ($pengguna->terkunci_sampai && $pengguna->terkunci_sampai->isFuture()) {
                return ['status' => 'locked'];
            }

            if ($pengguna->terkunci_sampai) {
                $pengguna->forceFill([
                    'gagal_login' => 0,
                    'terkunci_sampai' => null,
                ])->save();
            }

            if ($pengguna->status_aktif !== 'Aktif' || ! Hash::check($credentials['password'], $pengguna->password)) {
                $gagalLogin = $pengguna->gagal_login + 1;
                $pengguna->forceFill([
                    'gagal_login' => $gagalLogin,
                    'terkunci_sampai' => $gagalLogin >= $maxFailures ? now()->addSeconds(60) : null,
                ])->save();

                return ['status' => $gagalLogin >= $maxFailures ? 'locked' : 'invalid'];
            }

            $pengguna->forceFill([
                'gagal_login' => 0,
                'terkunci_sampai' => null,
            ])->save();

            return [
                'status' => 'success',
                'pengguna_id' => $pengguna->id,
            ];
        });

        if ($result['status'] === 'unknown') {
            if (RateLimiter::tooManyAttempts($unknownUserKey, $maxFailures)) {
                $result['status'] = 'locked';
            } else {
                RateLimiter::hit($unknownUserKey, 60);
                if (RateLimiter::tooManyAttempts($unknownUserKey, $maxFailures)) {
                    $result['status'] = 'locked';
                }
            }
        }

        if ($result['status'] !== 'success') {
            $message = $result['status'] === 'locked'
                ? 'Akun terkunci sementara. Silakan coba kembali setelah 60 detik.'
                : 'Username atau kata sandi tidak valid.';

            return back()
                ->withErrors(['username' => $message])
                ->onlyInput('username');
        }

        RateLimiter::clear($unknownUserKey);
        Auth::login(Pengguna::query()->findOrFail($result['pengguna_id']), $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('portal.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
