@extends('layouts.portal')

@section('title', ($question->exists ? 'Edit' : 'Tambah').' Butir Soal')

@push('head')
    <style>
        .question-number { display: inline-grid; min-width: 2.25rem; min-height: 2.25rem; place-items: center; border: 1px solid currentColor; border-radius: .5rem; padding: .25rem; font-weight: 700; }
        .question-number--valid { color: #166534; background: #dcfce7; }
        .question-number--draft { color: #854d0e; background: #fef9c3; }
        .question-number--current { color: #991b1b; background: #fee2e2; }
        .question-number:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
    </style>
@endpush

@section('content')
    @if (session('status'))
        <div role="status" class="mx-auto mb-4 max-w-5xl rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mx-auto mb-5 max-w-5xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Periksa kembali data soal.</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $activeType = old('tipe_soal', $question->tipe_soal);
        $storedOptions = $question->opsi_json ?? [];
        $pgOptions = old('opsi', collect($storedOptions['options'] ?? [])->pluck('teks')->all());
        if (! is_array($pgOptions) || count($pgOptions) !== $bank->opsi_pg) {
            $pgOptions = collect(range(0, $bank->opsi_pg - 1))->map(fn ($index) => $pgOptions[$index] ?? '')->all();
        }
        $statements = old('pernyataan', collect($storedOptions['statements'] ?? [])->map(fn ($statement) => ['teks' => $statement['teks'] ?? ''])->all());
        if (! is_array($statements) || count($statements) < 2) {
            $statements = array_pad(is_array($statements) ? $statements : [], 2, ['teks' => '']);
        }
        $matchPairs = old('pasangan', collect($storedOptions['kiri'] ?? [])->map(fn ($left, $index) => ['kiri' => $left, 'kanan' => $storedOptions['kanan'][$index] ?? ''])->all());
        if (! is_array($matchPairs) || count($matchPairs) < 2) {
            $matchPairs = array_pad(is_array($matchPairs) ? $matchPairs : [], 2, ['kiri' => '', 'kanan' => '']);
        }
        $oldAnswerKey = old('kunci_opsi', $question->kunci_jawaban_json);
        $complexKeys = is_array($oldAnswerKey) ? $oldAnswerKey : [];
        $statementKeys = old('kunci_pernyataan', is_array($question->kunci_jawaban_json) ? $question->kunci_jawaban_json : []);
    @endphp

    <nav aria-label="Nomor soal" class="mx-auto mb-5 max-w-5xl rounded-xl border border-slate-200 bg-white p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">Nomor Soal</h2>
            @if ($question->exists)
                <a data-question-navigation href="{{ route('portal.question-banks.questions.create', $bank->id) }}" class="text-sm font-semibold text-blue-700 hover:underline">Tambah Soal Baru</a>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($questionNumbers as $item)
                @php
                    $state = $item->is_draft ? 'draft' : 'valid';
                    $status = $item->is_draft ? 'Draf' : 'Valid';
                @endphp
                @if ($item->id === $question->id)
                    <span class="question-number question-number--current" aria-current="page" aria-label="Soal {{ $loop->iteration }}, sedang dibuka, {{ $status }}">{{ $loop->iteration }}</span>
                @else
                    <a data-question-navigation class="question-number question-number--{{ $state }}" href="{{ route('portal.question-banks.questions.edit', [$bank->id, $item->id]) }}" title="{{ $status }}" aria-label="Soal {{ $loop->iteration }}, {{ $status }}">{{ $loop->iteration }}</a>
                @endif
            @endforeach
            @unless ($question->exists)
                <span class="question-number question-number--current" aria-current="page" aria-label="Soal baru {{ $questionNumbers->count() + 1 }}">{{ $questionNumbers->count() + 1 }}</span>
            @endunless
        </div>
        <p class="mt-3 text-xs text-slate-600">Hijau: valid · Kuning: draf · Merah: sedang dibuka</p>
    </nav>

    <form action="{{ $question->exists ? route('portal.question-banks.questions.update', [$bank->id, $question->id]) : route('portal.question-banks.questions.store', $bank->id) }}" method="POST" enctype="multipart/form-data" class="mx-auto max-w-5xl space-y-5">
        @csrf
        <input type="hidden" name="lanjut_edit" value="1">
        @if ($question->exists)
            @method('PUT')
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">{{ $question->exists ? 'Edit Butir Soal' : 'Tambah Butir Soal' }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $bank->kode_bank }} · {{ $bank->mataPelajaran->nama_mapel }} · {{ $bank->opsi_pg }} opsi PG</p>
                </div>
                <a href="{{ route('portal.question-banks.questions.index', $bank->id) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50">Kembali ke Soal</a>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="tipe_soal" class="mb-1.5 block text-sm font-semibold">Tipe Soal</label>
                    <select id="tipe_soal" name="tipe_soal" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @foreach ($tipeSoal as $type => $label)
                            <option value="{{ $type }}" @selected($activeType === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('tipe_soal')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section data-image-field class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <label class="mb-2 block text-sm font-semibold">Pertanyaan / Stimulus</label>
            <div class="overflow-hidden rounded-xl border border-slate-300">
                <div class="flex flex-wrap items-center gap-1.5 border-b border-slate-300 bg-slate-100 p-2">
                    <button type="button" data-rte-cmd="bold" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-sm font-bold" aria-label="Tebal">B</button>
                    <button type="button" data-rte-cmd="italic" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-sm italic" aria-label="Miring">I</button>
                    <button type="button" data-rte-cmd="underline" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-sm underline" aria-label="Garis bawah">U</button>
                    <button type="button" data-rte-cmd="insertUnorderedList" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">• List</button>
                    <button type="button" data-rte-cmd="insertOrderedList" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">1. List</button>
                    <button type="button" data-rte-cmd="superscript" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">x²</button>
                    <button type="button" data-rte-cmd="subscript" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">x₂</button>
                    <button type="button" data-rte-code class="rounded border border-slate-300 bg-white px-2.5 py-1 font-mono text-xs">Kode</button>
                    <label class="ml-auto cursor-pointer rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                        Upload Gambar Soal
                        <input type="file" name="gambar_soal" accept=".jpg,.jpeg,.png,.webp,.gif" class="sr-only">
                    </label>
                </div>
                <div id="rich-editor" contenteditable="true" role="textbox" aria-multiline="true" class="min-h-36 bg-white p-4 text-sm leading-relaxed focus:outline-none">{!! $questionHtml !!}</div>
                <textarea id="pertanyaan_html" name="pertanyaan_html" class="hidden">{{ old('pertanyaan_html', $question->pertanyaan_html) }}</textarea>
            </div>
            @error('pertanyaan_html')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            @include('bank-soal.questions.image-preview', ['previewAlt' => 'Pratinjau gambar soal'])
            @foreach ($question->media_json['soal'] ?? [] as $name)
                <div class="mt-2"><x-question-media :media="\App\Services\BankSoalMedia::resolve($bank->id, $name)" show-missing /></div>
            @endforeach
            @error('gambar_soal')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            @if ($question->gambar_soal_path)
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <img src="{{ asset('storage/'.$question->gambar_soal_path) }}" alt="Gambar soal saat ini" class="max-h-28 rounded-lg border border-slate-200">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="hapus_gambar_soal" value="1" @checked(old('hapus_gambar_soal')) class="rounded border-slate-300 text-red-600">
                        Hapus gambar saat ini
                    </label>
                </div>
            @endif
            @if (! empty($storedOptions['word_question']))
                <p class="mt-2 text-xs text-slate-500">Penanda [Rumus] dan [Gambar] mewakili isi dari Word. Saat teks pada soal atau opsi diubah, isi Word di bagian itu diganti dengan teks baru.</p>
            @endif
            <p class="mt-2 text-xs text-slate-500">Gunakan tombol Kode untuk sintaks. Tempelan masuk sebagai teks biasa; HTML berbahaya dibersihkan di server. Format gambar: JPG, PNG, WebP, atau GIF; maksimal 2 MB.</p>
        </section>

        <section data-type-fields="PG" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="font-bold">Opsi Pilihan Ganda</h2>
                <p class="mt-1 text-sm text-slate-500">Isi {{ $bank->opsi_pg }} opsi dan pilih satu kunci jawaban. Opsi dapat berisi teks, gambar, atau keduanya.</p>
            </div>
            <div class="space-y-3">
                @foreach (range(0, $bank->opsi_pg - 1) as $index)
                    @php($existingOption = $storedOptions['options'][$index] ?? [])
                    <div data-image-field class="rounded-xl border border-slate-200 p-3">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <label class="flex items-center gap-2 text-sm font-bold">
                                <input type="radio" name="kunci_opsi" value="{{ $index }}" @checked((string) old('kunci_opsi', is_array($oldAnswerKey) ? '' : $oldAnswerKey) === (string) $index) class="border-slate-300 text-blue-600">
                                {{ chr(65 + $index) }} — Kunci
                            </label>
                            <input name="opsi[{{ $index }}]" value="{{ $pgOptions[$index] ?? '' }}" maxlength="2000" placeholder="Teks opsi {{ chr(65 + $index) }}" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <label class="cursor-pointer rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50">
                                Gambar opsi
                                <input type="file" name="gambar_opsi[{{ $index }}]" accept=".jpg,.jpeg,.png,.webp,.gif" class="sr-only">
                            </label>
                        </div>
                        @include('bank-soal.questions.image-preview', ['previewAlt' => 'Pratinjau gambar opsi '.chr(65 + $index)])
                        <x-question-media :media="\App\Services\BankSoalMedia::resolve($bank->id, $question->media_json['opsi'][$index] ?? null)" show-missing />
                        @if (! empty($existingOption['gambar_path']))
                            <div class="mt-3 flex items-center gap-3">
                                <img src="{{ asset('storage/'.$existingOption['gambar_path']) }}" alt="Gambar opsi {{ chr(65 + $index) }}" class="h-14 w-14 rounded border border-slate-200 object-cover">
                                <label class="flex items-center gap-2 text-xs text-slate-600">
                                    <input type="checkbox" name="hapus_gambar_opsi[{{ $index }}]" value="1" @checked(old("hapus_gambar_opsi.{$index}")) class="rounded border-slate-300 text-red-600">
                                    Hapus gambar opsi ini
                                </label>
                            </div>
                        @endif
                        @error("opsi.{$index}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                        @error("gambar_opsi.{$index}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            @error('kunci_opsi')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <section data-type-fields="PG_KOMPLEKS" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="font-bold">Opsi PG Kompleks</h2>
                <p class="mt-1 text-sm text-slate-500">Isi {{ $bank->opsi_pg }} opsi dan pilih satu atau lebih kunci jawaban.</p>
            </div>
            <div class="space-y-3">
                @foreach (range(0, $bank->opsi_pg - 1) as $index)
                    @php($existingOption = $storedOptions['options'][$index] ?? [])
                    <div data-image-field class="rounded-xl border border-slate-200 p-3">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <label class="flex items-center gap-2 text-sm font-bold">
                                <input type="checkbox" name="kunci_opsi[]" value="{{ $index }}" @checked(in_array((string) $index, array_map('strval', $complexKeys), true)) class="rounded border-slate-300 text-blue-600">
                                {{ chr(65 + $index) }} — Kunci
                            </label>
                            <input name="opsi[{{ $index }}]" value="{{ $pgOptions[$index] ?? '' }}" maxlength="2000" placeholder="Teks opsi {{ chr(65 + $index) }}" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <label class="cursor-pointer rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50">
                                Gambar opsi
                                <input type="file" name="gambar_opsi[{{ $index }}]" accept=".jpg,.jpeg,.png,.webp,.gif" class="sr-only">
                            </label>
                        </div>
                        @include('bank-soal.questions.image-preview', ['previewAlt' => 'Pratinjau gambar opsi '.chr(65 + $index)])
                        <x-question-media :media="\App\Services\BankSoalMedia::resolve($bank->id, $question->media_json['opsi'][$index] ?? null)" show-missing />
                        @if (! empty($existingOption['gambar_path']))
                            <div class="mt-3 flex items-center gap-3">
                                <img src="{{ asset('storage/'.$existingOption['gambar_path']) }}" alt="Gambar opsi {{ chr(65 + $index) }}" class="h-14 w-14 rounded border border-slate-200 object-cover">
                                <label class="flex items-center gap-2 text-xs text-slate-600">
                                    <input type="checkbox" name="hapus_gambar_opsi[{{ $index }}]" value="1" @checked(old("hapus_gambar_opsi.{$index}")) class="rounded border-slate-300 text-red-600">
                                    Hapus gambar opsi ini
                                </label>
                            </div>
                        @endif
                        @error("opsi.{$index}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                        @error("gambar_opsi.{$index}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            @error('kunci_opsi')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <section data-type-fields="BENAR_SALAH" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold">Pernyataan Benar / Salah</h2>
                    <p class="mt-1 text-sm text-slate-500">Tentukan kunci jawaban untuk setiap pernyataan.</p>
                </div>
                <button type="button" data-add-row="statement" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50">Tambah Pernyataan</button>
            </div>
            <div id="statements-list" class="space-y-2">
                @foreach ($statements as $index => $statement)
                    <div class="grid gap-2 sm:grid-cols-[1fr_150px]">
                        <input name="pernyataan[{{ $index }}][teks]" value="{{ $statement['teks'] ?? '' }}" maxlength="2000" placeholder="Teks pernyataan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <select name="kunci_pernyataan[{{ $index }}]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @php($statementKey = $statementKeys[$index] ?? null)
                            <option value="">Pilih kunci</option>
                            <option value="1" @selected(in_array($statementKey, [true, 1, '1'], true))>Benar</option>
                            <option value="0" @selected(in_array($statementKey, [false, 0, '0'], true))>Salah</option>
                        </select>
                    </div>
                @endforeach
            </div>
            @error('pernyataan')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('kunci_pernyataan')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <section data-type-fields="MENJODOHKAN" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold">Pasangan Menjodohkan</h2>
                    <p class="mt-1 text-sm text-slate-500">Isi pasangan jawaban yang benar pada setiap baris.</p>
                </div>
                <button type="button" data-add-row="pair" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50">Tambah Pasangan</button>
            </div>
            <div id="pairs-list" class="space-y-2">
                @foreach ($matchPairs as $index => $pair)
                    <div class="grid gap-2 sm:grid-cols-2">
                        <input name="pasangan[{{ $index }}][kiri]" value="{{ $pair['kiri'] ?? '' }}" maxlength="2000" placeholder="Premis kiri" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <input name="pasangan[{{ $index }}][kanan]" value="{{ $pair['kanan'] ?? '' }}" maxlength="2000" placeholder="Pasangan kanan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                @endforeach
            </div>
            @error('pasangan')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <section data-type-fields="ISIAN_SINGKAT" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <label for="kunci_isian" class="mb-1.5 block text-sm font-semibold">Kunci Jawaban Isian Singkat</label>
            <input id="kunci_isian" name="kunci_isian" value="{{ old('kunci_isian', $question->kunci_jawaban_json['jawaban'] ?? '') }}" maxlength="2000" placeholder="Contoh: DHCP" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
            @error('kunci_isian')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <section data-type-fields="ESAI" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <label for="rubrik_esai" class="mb-1.5 block text-sm font-semibold">Rubrik Penilaian Esai</label>
            <textarea id="rubrik_esai" name="rubrik_esai" rows="4" maxlength="10000" placeholder="Uraikan kriteria atau kata kunci penilaian." class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">{{ old('rubrik_esai', $question->rubrik_esai) }}</textarea>
            @error('rubrik_esai')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <a href="{{ route('portal.question-banks.questions.index', $bank->id) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan Soal</button>
            @if (! $question->exists || $question->is_draft)
                <button type="submit" name="simpan_draf" value="1" class="rounded-lg border border-amber-300 bg-amber-50 px-5 py-2.5 text-sm font-semibold text-amber-900">Simpan Draf</button>
            @endif
        </div>
    </form>

    <script>
        (() => {
            const form = document.querySelector('form[enctype="multipart/form-data"]');
            const typeSelect = document.getElementById('tipe_soal');
            const editor = document.getElementById('rich-editor');
            const htmlField = document.getElementById('pertanyaan_html');
            let changed = @json($errors->any());
            form.addEventListener('input', () => { changed = true; });
            form.addEventListener('change', () => { changed = true; });
            document.querySelectorAll('[data-question-navigation]').forEach((link) => {
                link.addEventListener('click', (event) => {
                    if (changed && ! window.confirm('Perubahan belum disimpan. Tetap pindah soal?')) {
                        event.preventDefault();
                    }
                });
            });

            form.querySelectorAll('[data-image-field]').forEach((field) => {
                const input = field.querySelector('input[type="file"]');
                const preview = field.querySelector('[data-image-preview]');
                const image = preview.querySelector('img');
                const status = preview.querySelector('[role="status"]');
                let objectUrl;

                const updatePreview = () => {
                    if (objectUrl) URL.revokeObjectURL(objectUrl);
                    const file = input.files[0];
                    objectUrl = file ? URL.createObjectURL(file) : null;
                    image.hidden = true;
                    if (objectUrl) image.src = objectUrl;
                    else image.removeAttribute('src');
                    preview.hidden = !file;
                    status.textContent = file ? `Dipilih, belum disimpan: ${file.name}` : '';
                };

                image.addEventListener('load', () => { image.hidden = false; });
                image.addEventListener('error', () => {
                    image.hidden = true;
                    if (input.files.length) status.textContent += ' (pratinjau tidak tersedia)';
                });
                input.addEventListener('change', updatePreview);
                preview.querySelector('button').addEventListener('click', () => {
                    input.value = '';
                    updatePreview();
                    input.focus();
                });
            });

            const setActiveType = () => {
                document.querySelectorAll('[data-type-fields]').forEach((section) => {
                    const active = section.dataset.typeFields === typeSelect.value;
                    section.hidden = !active;
                    section.querySelectorAll('input, select, textarea, button').forEach((control) => {
                        control.disabled = !active;
                    });
                });
            };

            document.querySelectorAll('[data-rte-cmd]').forEach((button) => {
                button.addEventListener('click', () => {
                    editor.focus();
                    document.execCommand(button.dataset.rteCmd, false, null);
                });
            });

            document.querySelector('[data-rte-code]').addEventListener('click', () => {
                const selection = window.getSelection();
                const range = selection && selection.rangeCount ? selection.getRangeAt(0) : null;
                const code = document.createElement('code');
                const pre = document.createElement('pre');

                code.textContent = range && editor.contains(range.commonAncestorContainer) ? range.toString() : '';
                pre.appendChild(code);

                if (range && editor.contains(range.commonAncestorContainer)) {
                    range.deleteContents();
                    range.insertNode(pre);
                    range.setStartAfter(pre);
                    range.collapse(true);
                    selection.removeAllRanges();
                    selection.addRange(range);
                } else {
                    editor.appendChild(pre);
                }

                editor.focus();
            });

            editor.addEventListener('paste', (event) => {
                const text = event.clipboardData ? event.clipboardData.getData('text/plain') : null;
                const selection = window.getSelection();

                if (text === null || !selection || !selection.rangeCount) {
                    return;
                }

                const range = selection.getRangeAt(0);
                if (!editor.contains(range.commonAncestorContainer)) {
                    return;
                }

                event.preventDefault();
                range.deleteContents();

                const fragment = document.createDocumentFragment();
                text.split(/\r\n?|\n/).forEach((line, index) => {
                    if (index > 0) {
                        fragment.appendChild(document.createElement('br'));
                    }
                    fragment.appendChild(document.createTextNode(line));
                });

                const lastNode = fragment.lastChild;
                range.insertNode(fragment);
                if (lastNode) {
                    range.setStartAfter(lastNode);
                    range.collapse(true);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
            });

            typeSelect.addEventListener('change', setActiveType);
            setActiveType();

            form.addEventListener('submit', () => {
                htmlField.value = editor.innerHTML.trim();
            });

            document.querySelectorAll('[data-add-row]').forEach((button) => {
                button.addEventListener('click', () => {
                    const kind = button.dataset.addRow;
                    const list = document.getElementById(kind === 'statement' ? 'statements-list' : 'pairs-list');
                    const index = list.children.length;
                    const row = document.createElement('div');
                    row.className = kind === 'statement' ? 'grid gap-2 sm:grid-cols-[1fr_150px]' : 'grid gap-2 sm:grid-cols-2';

                    if (kind === 'statement') {
                        row.innerHTML = `<input name="pernyataan[${index}][teks]" maxlength="2000" placeholder="Teks pernyataan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><select name="kunci_pernyataan[${index}]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Pilih kunci</option><option value="1">Benar</option><option value="0">Salah</option></select>`;
                    } else {
                        row.innerHTML = `<input name="pasangan[${index}][kiri]" maxlength="2000" placeholder="Premis kiri" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><input name="pasangan[${index}][kanan]" maxlength="2000" placeholder="Pasangan kanan" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">`;
                    }

                    row.querySelectorAll('input, select').forEach((control) => {
                        control.disabled = typeSelect.value !== (kind === 'statement' ? 'BENAR_SALAH' : 'MENJODOHKAN');
                    });
                    list.appendChild(row);
                    changed = true;
                });
            });
        })();
    </script>
@endsection
