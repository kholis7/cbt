@extends('layouts.portal')

@section('title', 'Daftar Bank Soal')

@section('content')
    <style>
        .bank-card-summary { padding-bottom: 4rem; }
        .bank-card-actions { position: absolute; top: 4.5rem; left: 1rem; }
        @media (min-width: 640px) {
            .bank-card-summary { padding-right: 18rem; padding-bottom: 1rem; }
            .bank-card-actions { top: 1rem; right: 1rem; left: auto; }
        }
    </style>
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @error('hapus')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror
    @error('kode_bank')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror
    @error('guru_id')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-lg font-bold">Bank Soal</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ auth()->user()->peran === 'guru' ? 'Kelola bank soal milik Anda.' : 'Kelola bank soal dan guru pengampu.' }}
                </p>
            </div>
            <a href="{{ route('portal.question-banks.create') }}" class="inline-flex justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Tambah Bank Soal</a>
        </div>

        <form method="GET" action="{{ route('portal.question-banks.index') }}" class="mt-5 flex flex-col gap-3 sm:flex-row">
            <label for="cari" class="sr-only">Cari bank soal</label>
            <input id="cari" name="cari" type="search" value="{{ $cari }}" placeholder="Cari kode, mata pelajaran, guru, jurusan, atau kelas"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            <label for="validitas" class="sr-only">Validitas bank soal</label>
            <select id="validitas" name="validitas" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua validitas</option>
                <option value="valid" @selected($validitas === 'valid')>Valid</option>
                <option value="belum-valid" @selected($validitas === 'belum-valid')>Belum Valid</option>
            </select>
            <label for="per_halaman" class="sr-only">Jumlah data per halaman</label>
            <select id="per_halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([10, 25, 50, 100] as $jumlah)
                    <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }} per halaman</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50">Terapkan</button>
        </form>
    </section>

    <section class="mt-5 space-y-3">
        @forelse ($banks as $bank)
            @php($issues = $readiness[$bank->id])
            @php($actionClass = 'inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold focus-visible:ring-2')
            <article class="relative rounded-2xl border border-slate-200 bg-white shadow-sm">
                <details>
                <summary class="bank-card-summary block cursor-pointer list-none rounded-t-2xl p-4 hover:bg-slate-50 focus-visible:ring-2 [&::-webkit-details-marker]:hidden">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="min-w-0 truncate font-mono text-sm font-bold text-slate-900">{{ $bank->kode_bank }}</span>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $bank->status_aktif ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $bank->status_aktif ? 'Aktif' : 'Tidak Aktif' }}</span>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $issues ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }}">
                                {{ $issues ? 'Belum Valid' : 'Siap Ujian' }}
                            </span>
                        </div>
                        <p class="mt-1 truncate text-sm text-slate-600">{{ $bank->mataPelajaran->nama_mapel }} · {{ $bank->guru->nama }}</p>
                    </div>
                </summary>
                <div class="border-t border-slate-100 p-4">
                    @if ($issues)
                        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <h3 class="font-semibold">Yang perlu diperbaiki</h3>
                            <ul class="mt-1 list-inside list-disc space-y-1">
                                @foreach ($issues as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Target Jurusan & Kelas</h3>
                            <p class="mt-2 text-sm text-slate-700">{{ $bank->kejuruan->pluck('nama')->join(', ') ?: '-' }}</p>
                            <p class="mt-1 text-sm text-slate-500">{{ $bank->kelas->pluck('nama')->join(', ') ?: '-' }}</p>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Pengaturan Pilihan Ganda</h3>
                            <p class="mt-2 text-sm text-slate-700">{{ $bank->opsi_pg }} opsi jawaban</p>
                            <p class="mt-1 text-sm text-slate-500">{{ $bank->file_pendukung_count }} file pendukung · {{ $bank->jadwal_ujian_count }} jadwal</p>
                        </div>
                    </div>

                    @if (is_array($bank->komposisi_json))
                        <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                            <table class="w-full min-w-[560px] text-left text-sm">
                                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th scope="col" class="px-3 py-2.5">Tipe Soal</th>
                                        <th scope="col" class="px-3 py-2.5">Dibuat</th>
                                        <th scope="col" class="px-3 py-2.5">Tampil</th>
                                        <th scope="col" class="px-3 py-2.5">Bobot</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ([
                                        'PG' => 'Pilihan Ganda',
                                        'PG_KOMPLEKS' => 'PG Kompleks',
                                        'BENAR_SALAH' => 'Benar / Salah',
                                        'MENJODOHKAN' => 'Menjodohkan',
                                        'ISIAN_SINGKAT' => 'Isian Singkat',
                                        'ESAI' => 'Esai / Uraian',
                                    ] as $tipe => $label)
                                        @php($rincian = $bank->komposisi_json[$tipe] ?? [])
                                        <tr>
                                            <th scope="row" class="px-3 py-2 font-medium">{{ $label }}</th>
                                            <td class="px-3 py-2">{{ $rincian['created'] ?? 0 }}</td>
                                            <td class="px-3 py-2">{{ $rincian['shown'] ?? 0 }}</td>
                                            <td class="px-3 py-2">{{ $rincian['weight'] ?? 0 }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-slate-500">Komposisi tipe soal belum diatur.</p>
                    @endif

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <p class="text-xs text-slate-500">Kelola isi soal untuk bank ini.</p>
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ route('portal.question-banks.questions.index', $bank->id) }}" class="{{ $actionClass }} border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i> View Soal
                            </a>
                            <a href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'tambah' => 1]).'#tambah-soal' }}" class="{{ $actionClass }} border-blue-600 bg-blue-600 text-white hover:bg-blue-700">
                                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Soal
                            </a>
                        </div>
                    </div>
                </div>
                </details>
                <div class="bank-card-actions flex items-center gap-2">
                <a href="{{ route('portal.question-banks.edit', $bank->id) }}" class="{{ $actionClass }} border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Edit
                </a>
                <details class="relative">
                    <summary class="{{ $actionClass }} cursor-pointer list-none border-slate-300 bg-white text-slate-700 hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
                        <i class="fa-solid fa-copy" aria-hidden="true"></i> Copy
                    </summary>
                    <form action="{{ route('portal.question-banks.copy', $bank->id) }}" method="POST" class="absolute left-0 z-10 sm:left-auto sm:right-0 mt-2 w-72 space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xl">
                        @csrf
                        <div>
                            <label for="copy_code_{{ $bank->id }}" class="mb-1 block text-xs font-semibold">Kode bank baru</label>
                            <input id="copy_code_{{ $bank->id }}" name="kode_bank" maxlength="255" pattern="[A-Za-z0-9._-]+" required placeholder="{{ $bank->kode_bank }}-COPY" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase">
                        </div>
                        @if (auth()->user()->peran === 'admin')
                            <div>
                                <label for="copy_guru_{{ $bank->id }}" class="mb-1 block text-xs font-semibold">Guru pengampu</label>
                                <select id="copy_guru_{{ $bank->id }}" name="guru_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    @foreach ($guruOptions as $guru)
                                        <option value="{{ $guru->id }}" @selected($guru->id === $bank->guru_id)>{{ $guru->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <button type="submit" class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">Salin Bank dan Soal</button>
                        <p class="text-xs leading-relaxed text-slate-500">Jadwal ujian dan riwayat peserta tidak disalin.</p>
                    </form>
                </details>
                <form action="{{ route('portal.question-banks.destroy', $bank->id) }}" method="POST" onsubmit="return confirm('Hapus bank soal ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="{{ $actionClass }} border-red-200 bg-white text-red-700 hover:bg-red-50">
                        <i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus
                    </button>
                </form>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white px-5 py-12 text-center text-sm text-slate-500">
                Belum ada bank soal{{ $cari ? ' yang cocok dengan pencarian ini' : '' }}.
            </div>
        @endforelse
    </section>

    @if ($banks->hasPages())
        <div class="mt-4 rounded-xl border border-slate-200 bg-white px-4 py-3">{{ $banks->links() }}</div>
    @endif
@endsection
