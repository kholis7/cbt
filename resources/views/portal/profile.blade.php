@extends('layouts.portal')

@section('title', 'Profil')

@section('content')
    @php
        $roleLabels = ['admin' => 'Admin / Proktor', 'guru' => 'Guru Mapel', 'siswa' => 'Peserta Didik'];
        $roleLabel = $roleLabels[$pengguna->peran] ?? 'Pengguna';
        $profileFields = [
            'Username' => $pengguna->username,
            'Peran' => $roleLabel,
            'Status akun' => $pengguna->status_aktif,
            'NIP' => $pengguna->nip,
            'Nomor peserta' => $pengguna->no_peserta,
            'Kelas' => $pengguna->kelas?->nama,
        ];
    @endphp

    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Profil Akun</h2>
            <p class="mt-1 text-sm text-slate-500">Informasi akun Anda.</p>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center gap-4 border-b border-slate-100 p-5 sm:p-6">
                <x-user-avatar :user="$pengguna" size="h-16 w-16" />
                <div class="min-w-0">
                    <h3 class="truncate text-lg font-bold text-slate-900">{{ $pengguna->nama }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ $roleLabel }}</p>
                </div>
            </div>

            <dl class="grid gap-x-6 sm:grid-cols-2">
                @foreach ($profileFields as $label => $value)
                    @if (filled($value))
                        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</dt>
                            <dd class="mt-1 wrap-break-word text-sm font-medium text-slate-800">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>
    </div>
@endsection
