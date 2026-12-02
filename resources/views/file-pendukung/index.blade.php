@extends('layouts.portal')

@section('title', 'File Pendukung')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold">File Pendukung Ujian</h2>
        <p class="mt-1 text-sm text-slate-500">Kelola gambar, audio, video, dan dokumen yang terkait dengan bank soal.</p>

        <form action="{{ route('portal.supporting-files.store') }}" method="POST" enctype="multipart/form-data" class="mt-5 grid gap-4 lg:grid-cols-[1fr_1.5fr_auto] lg:items-end">
            @csrf
            <div>
                <label for="bank_soal_id" class="mb-1.5 block text-sm font-semibold">Bank Soal</label>
                <select id="bank_soal_id" name="bank_soal_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    <option value="">Pilih bank soal</option>
                    @foreach ($banks as $bank)
                        <option value="{{ $bank->id }}" @selected((string) old('bank_soal_id', $selectedBankId) === (string) $bank->id)>{{ $bank->kode_bank }} — {{ $bank->mataPelajaran->nama_mapel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="file_pendukung" class="mb-1.5 block text-sm font-semibold">Pilih File</label>
                <input id="file_pendukung" name="file" type="file" required accept=".jpg,.jpeg,.png,.gif,.mp3,.wav,.pdf,.doc,.docx,.txt,.mp4" class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                <p class="mt-1 text-xs text-slate-500">JPG, PNG, GIF, MP3, WAV, PDF, DOC/DOCX, TXT, MP4; maksimal 20 MB.</p>
            </div>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Unggah File</button>
        </form>
    </section>

    <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('portal.supporting-files.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label for="filter_bank" class="mb-1 block text-xs font-semibold">Filter Bank Soal</label>
                <select id="filter_bank" name="bank_soal_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua bank soal</option>
                    @foreach ($banks as $bank)
                        <option value="{{ $bank->id }}" @selected($selectedBankId === $bank->id)>{{ $bank->kode_bank }} — {{ $bank->mataPelajaran->nama_mapel }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50">Terapkan</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3">Nama File</th>
                        <th scope="col" class="px-3 py-3">Bank Soal</th>
                        <th scope="col" class="px-3 py-3">Tipe</th>
                        <th scope="col" class="px-3 py-3">Ukuran</th>
                        <th scope="col" class="px-3 py-3">Tanggal</th>
                        <th scope="col" class="px-3 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($files as $file)
                        <tr>
                            <td class="max-w-xs truncate px-3 py-3 font-medium">{{ $file->nama_file }}</td>
                            <td class="px-3 py-3">{{ $file->kode_bank }}<span class="block text-xs text-slate-500">{{ $file->bankSoal?->mataPelajaran?->nama_mapel }}</span></td>
                            <td class="px-3 py-3 text-xs text-slate-600">{{ $file->tipe_file }}</td>
                            <td class="whitespace-nowrap px-3 py-3">{{ number_format($file->ukuran_kb) }} KB</td>
                            <td class="whitespace-nowrap px-3 py-3 text-xs text-slate-500">{{ $file->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-3">
                                    <a href="{{ asset('storage/'.$file->path_file) }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline">Buka</a>
                                    <form action="{{ route('portal.supporting-files.destroy', $file->id) }}" method="POST" onsubmit="return confirm('Hapus file pendukung ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-red-700 hover:underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-10 text-center text-slate-500">Belum ada file pendukung untuk bank yang dipilih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($files->hasPages())
            <div class="mt-4 border-t border-slate-100 pt-4">{{ $files->links() }}</div>
        @endif
    </section>
    <section class="mt-5 rounded-xl border border-slate-200 bg-white p-4">
        <h2 class="mb-3 text-lg font-bold text-slate-900">Media Soal dan Opsi</h2>
        <div class="space-y-3">
            @forelse ($questionMedia as $question)
                <article class="rounded-lg border border-slate-200 p-3">
                    <a class="font-semibold text-blue-700 hover:underline" href="{{ route('portal.question-banks.questions.edit', [$question->bank_soal_id, $question->id]) }}">
                        {{ $question->bankSoal->kode_bank }} &middot; {{ $question->nomor_impor ? 'Soal '.$question->nomor_impor : 'ID Soal '.$question->id }}
                    </a>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        @if ($question->gambar_soal_path || ! empty($question->media_json['soal']))
                            <div class="min-w-0 space-y-2">
                                <h3 class="text-sm font-semibold">Media Soal</h3>
                                @if ($question->gambar_soal_path)
                                    <img src="{{ asset('storage/'.$question->gambar_soal_path) }}" alt="Gambar soal" loading="lazy" class="max-h-36 max-w-full rounded object-contain">
                                @endif
                                @foreach ($question->media_json['soal'] ?? [] as $name)
                                    <x-question-media :media="\App\Services\BankSoalMedia::resolve($question->bank_soal_id, $name)" show-missing />
                                @endforeach
                            </div>
                        @endif
                        @foreach ($question->opsi_json['options'] ?? [] as $index => $option)
                            @php($name = $question->media_json['opsi'][$index] ?? null)
                            @if (! empty($option['gambar_path']) || $name)
                                <div class="min-w-0 space-y-2">
                                    <h3 class="text-sm font-semibold">Opsi {{ chr(65 + $index) }}</h3>
                                    @if (! empty($option['gambar_path']))
                                        <img src="{{ asset('storage/'.$option['gambar_path']) }}" alt="Gambar opsi {{ chr(65 + $index) }}" loading="lazy" class="max-h-36 max-w-full rounded object-contain">
                                    @endif
                                    <x-question-media :media="\App\Services\BankSoalMedia::resolve($question->bank_soal_id, $name)" show-missing />
                                </div>
                            @endif
                        @endforeach
                    </div>
                </article>
            @empty
                <p class="text-sm text-slate-500">Belum ada media soal pada bank yang dipilih.</p>
            @endforelse
        </div>
        @if ($questionMedia->hasPages())
            <div class="mt-4">{{ $questionMedia->links() }}</div>
        @endif
    </section>
@endsection
