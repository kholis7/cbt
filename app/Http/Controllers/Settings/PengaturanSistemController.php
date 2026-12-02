<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\PengaturanSistem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PengaturanSistemController extends Controller
{
    private const SETTINGS_ID = 1;

    private const DEFAULTS = [
        'batas_fokus_detik' => 10,
        'minimal_selesai_menit' => 0,
        'durasi_token_menit' => 15,
        'maks_gagal_login' => 5,
        'provider_ai' => 'Gemini 2.5 Pro',
    ];

    public function edit(): View
    {
        $pengaturan = PengaturanSistem::query()->find(self::SETTINGS_ID)
            ?? new PengaturanSistem(self::DEFAULTS);

        return view('settings.system', compact('pengaturan'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'batas_fokus_detik' => ['required', 'integer', 'min:1', 'max:65535'],
            'minimal_selesai_menit' => ['required', 'integer', 'min:0', 'max:65535'],
            'durasi_token_menit' => ['required', 'integer', 'min:1', 'max:65535'],
            'maks_gagal_login' => ['required', 'integer', 'min:1', 'max:65535'],
            'provider_ai' => ['required', Rule::in([
                'Gemini 2.5 Pro',
                'OpenAI GPT-4o',
                'Claude Sonnet',
            ])],
        ]);

        DB::transaction(function () use ($request, $data) {
            $pengaturan = PengaturanSistem::query()
                ->lockForUpdate()
                ->find(self::SETTINGS_ID);

            if (! $pengaturan) {
                $pengaturan = new PengaturanSistem;
                $pengaturan->id = self::SETTINGS_ID;
            }

            $pengaturan->fill($data)->save();

            LogAktivitas::query()->create([
                'aktor' => $request->user()->nama,
                'aksi' => 'Memperbarui pengaturan sistem',
                'tipe' => 'info',
            ]);
        });

        return redirect()
            ->route('portal.settings.system.edit')
            ->with('status', 'Pengaturan sistem berhasil disimpan.');
    }
}
