@extends('layouts.portal')

@section('title', 'AI Question Generator')

@section('content')
    <section class="mx-auto max-w-4xl space-y-6">
        <header>
            <h2 class="text-2xl font-bold">AI Question Generator</h2>
            <p class="mt-1 text-sm text-slate-600">Buat draf soal pilihan ganda dari materi ajar dan periksa kuncinya sebelum menyimpan.</p>
            @if ($selectedBank)
                <a href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $selectedBank->id, 'tambah' => 1]).'#tambah-soal' }}" class="mt-2 inline-block text-sm font-semibold text-blue-700 hover:underline">Kembali ke Tambah Soal</a>
            @endif
        </header>

        @if ($errors->any())
            <ul role="alert" class="list-disc rounded-xl border border-red-200 bg-red-50 p-4 pl-8 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($banks->isEmpty())
            <p class="rounded-xl border border-slate-200 bg-white p-5">Buat <a class="font-semibold underline focus-visible:ring-2" href="{{ route('portal.question-banks.create') }}">bank soal</a> untuk memulai.</p>
        @else
            <form method="POST" action="{{ route('portal.ai-generator.generate') }}" enctype="multipart/form-data" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold">Nama bank soal
                        <select name="bank" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">
                            <option value="">Pilih bank soal</option>
                            @foreach ($banks as $bank)
                                <option value="{{ $bank->id }}" @selected(old('bank', $selectedBank?->id ?? $draft['bank'] ?? null) == $bank->id)>{{ $bank->kode_bank }} — {{ $bank->mataPelajaran?->nama_mapel }} ({{ $bank->opsi_pg }} opsi)</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Jumlah soal
                        <select name="jumlah" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">
                            @foreach ([5, 10] as $jumlah)
                                <option value="{{ $jumlah }}" @selected(old('jumlah', count($draft['questions'] ?? []) ?: 5) == $jumlah)>{{ $jumlah }} soal</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold sm:col-span-2">Capaian Pembelajaran
                        <textarea name="tujuan" rows="2" maxlength="2000" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">{{ old('tujuan') }}</textarea>
                    </label>
                    <label class="min-w-0 text-sm font-semibold">Materi / Topik Pembelajaran
                        <textarea name="materi" rows="4" maxlength="12000" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">{{ old('materi') }}</textarea>
                    </label>
                    <label class="min-w-0 text-sm font-semibold">Instruksi Tambahan (opsional)
                        <textarea name="instruksi_tambahan" rows="4" maxlength="2000" placeholder="Contoh: Buat soal berbasis HOTS dengan studi kasus yang meminta siswa menganalisis dan mengevaluasi." class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">{{ old('instruksi_tambahan') }}</textarea>
                    </label>
                    <label class="min-w-0 text-sm font-semibold">Referensi materi (opsional)
                        <input type="file" name="referensi" accept=".pdf,.doc,.docx" aria-describedby="material-hint" class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">
                        <span id="material-hint" class="mt-1 block font-normal text-slate-600">PDF, DOC, atau DOCX berisi teks, maksimal 4 MB dan 30.000 karakter.</span>
                    </label>
                    <label class="text-sm font-semibold">Opsi per soal
                        <select name="opsi" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 focus-visible:ring-2">
                            @foreach ([4, 5] as $options)
                                <option value="{{ $options }}" @selected(old('opsi', $selectedBank?->opsi_pg ?? $draft['options'] ?? 4) == $options)>{{ $options }} opsi</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="text-sm text-slate-600">Teks dari materi dikirim ke provider yang dipilih Admin, {{ $provider }}. Gunakan materi tanpa data pribadi.</p>
                @if ($draft)
                    <p class="text-sm text-slate-600">Membuat draf baru akan menggantikan draf saat ini.</p>
                @endif
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-offset-2">Buat draf soal</button>
            </form>
        @endif

        @if ($draft)
            <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="draft-title">
                <h3 id="draft-title" class="text-lg font-bold">Tinjau {{ count($draft['questions']) }} soal</h3>
                <p class="mt-1 text-sm text-slate-600">Bank {{ $banks->firstWhere('id', $draft['bank'])->kode_bank }}. Dibuat dengan {{ $draft['provider'] }}.</p>
                <form method="POST" action="{{ route('portal.ai-generator.save') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="draft" value="{{ $draft['id'] }}">
                    <p class="text-sm text-slate-600">Centang soal yang cocok. Soal yang tidak dicentang akan dibuang setelah penyimpanan.</p>
                    <ol class="mt-4 list-none divide-y divide-slate-200">
                    @foreach ($draft['questions'] as $question)
                        <li class="py-4">
                            <label class="flex items-start gap-2 font-semibold">
                                <input type="checkbox" name="soal[]" value="{{ $loop->index }}" @checked(in_array((string) $loop->index, (array) old('soal', []))) class="mt-1 rounded border-slate-300 text-blue-600">
                                <span class="break-words">{{ $loop->iteration }}. {{ $question['prompt'] }}</span>
                            </label>
                            <ol class="mt-2 list-none space-y-1 pl-5 text-sm">
                                @foreach ($question['options'] as $option)
                                    <li class="break-words"><strong>{{ chr(65 + $loop->index) }}.</strong> {{ $option }} @if ($loop->index == $question['correct']) <strong class="text-emerald-800">(Kunci)</strong> @endif</li>
                                @endforeach
                            </ol>
                        </li>
                    @endforeach
                    </ol>
                    <button type="submit" class="mt-4 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-offset-2">Simpan soal terpilih</button>
                </form>
            </section>
        @endif
    </section>
@endsection
