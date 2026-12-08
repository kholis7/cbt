@extends('layouts.portal')

@section('title', 'Butir Soal — '.$bank->kode_bank)

@push('head')
    <style>
        .question-metadata { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: .25rem .5rem; margin: 0; }
        .question-sheet-logo { width: 76px; height: 76px; flex-shrink: 0; }
        .question-metadata > div { display: contents; }
        .question-metadata dd { display: flex; gap: .4rem; min-width: 0; margin: 0; overflow-wrap: anywhere; }
        .question-import-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
        @media (min-width: 768px) {
            .question-import-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .question-print-only { display: none; }
        .question-print-frame { position: fixed; top: 0; left: -1200px; width: 1000px; height: 800px; border: 0; }
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: white !important; }
            #portal-sidebar, #portal-backdrop, #portal-header, .question-no-print { display: none !important; }
            #portal-shell, #portal-body, #portal-content { display: block; min-height: 0; max-width: none; margin: 0; padding: 0; }
            .question-sheet-header { break-inside: avoid; border: 0 !important; border-bottom: 1px solid #334155 !important; border-radius: 0 !important; padding: 0 0 12px !important; }
            .question-section-title { break-after: avoid; }
            .question-type-card { margin: 0 0 6px !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; }
            .question-type-card > * + * { margin-top: 2px !important; margin-bottom: 0 !important; }
            .question-sheet-item { break-inside: avoid; padding: 2px 0 !important; font-size: 11px; line-height: 1.25; }
            .question-sheet-item p { margin: 0; }
            .question-sheet-item .question-key { margin: 0 0 1lh; }
            .question-type-card > .question-sheet-item-without-key:not(:last-child) { padding-bottom: 1lh !important; }
            .question-sheet-item .question-options { margin-top: 2px; gap: 2px 8px; }
            .question-sheet-item .question-options li, .question-sheet-item .question-statement { margin: 0; padding: 1px 0; border: 0; background: none; }
            .question-sheet-item img { max-width: 100%; }
            .question-sheet-item audio, .question-sheet-item video { display: none; }
            .question-print-only { display: block; }
            .question-answer-line { height: 1.6em; border-bottom: 1px solid #64748b; }
        }
    </style>
@endpush

@section('content')
    @if ($printMode)
        <div class="question-no-print mb-5 flex flex-wrap items-center gap-3">
            <button type="button" data-reprint class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white">Cetak Ulang</button>
            <a href="{{ route('portal.question-banks.questions.index', $bank->id) }}" class="text-sm font-semibold text-blue-700">Kembali ke View Soal</a>
        </div>
    @else
    <div class="question-no-print">
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @error('hapus')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror
    @error('media_zip')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror
    @if ($errors->has('file'))
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->get('file') as $message)
                    @if (is_array($message))
                        @foreach ($message as $item)<li>{{ $item }}</li>@endforeach
                    @else
                        <li>{{ $message }}</li>
                    @endif
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('portal.question-banks.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">← Daftar Bank Soal</a>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($hasPrintableQuestions)
                <a data-print-question-sheet href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'cetak' => 1]) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold">Cetak tanpa Jawaban</a>
                <a data-print-question-sheet href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'cetak' => 1, 'jawaban' => 1]) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold">Cetak dengan Jawaban</a>
            @endif
            @if ($bank->butir_soal_count > 0)
                <form method="POST" action="{{ route('portal.question-banks.questions.destroy-all', $bank->id) }}" onsubmit="return confirm('Hapus seluruh {{ $bank->butir_soal_count }} soal dari bank ini secara permanen? Jawaban dan nilai ujian yang terkait juga akan dihapus.')">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="konfirmasi" value="1">
                    <button type="submit" class="rounded-lg border border-red-200 bg-white px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50">
                        Kosongkan Semua Soal ({{ $bank->butir_soal_count }})
                    </button>
                </form>
            @endif
            @unless (request()->boolean('tambah'))
                <a href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'tambah' => 1]).'#tambah-soal' }}" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Tambah Soal</a>
            @endunless
        </div>
    </div>
    </div>
    @endif

    <header class="question-sheet-header mb-5 flex items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5">
        @if ($identity?->logo_path)
            <img src="{{ asset('storage/'.$identity->logo_path) }}" alt="Logo sekolah" class="question-sheet-logo object-contain">
        @else
            <span class="question-sheet-logo flex items-center justify-center rounded-lg bg-slate-100 font-bold">YP</span>
        @endif
        <div class="min-w-0">
            @unless ($printMode)
                <h2 class="mb-3 text-lg font-bold">View Soal · {{ $bank->kode_bank }}</h2>
            @endunless
            @if ($printWithAnswers)
                <p class="mb-2 text-sm font-semibold">Versi Guru dengan Kunci Jawaban</p>
            @endif
            <dl class="question-metadata text-sm">
                <div><dt class="font-semibold">Nama Ujian</dt><dd><span>:</span><span>{{ $examType?->nama ?: '—' }}</span></dd></div>
                <div><dt class="font-semibold">Mata Pelajaran</dt><dd><span>:</span><span>{{ $bank->mataPelajaran->nama_mapel }}</span></dd></div>
                <div><dt class="font-semibold">Tingkat | Jurusan</dt><dd><span>:</span><span>{{ $bank->kelas->pluck('level.kode')->filter()->unique()->join(', ') ?: '—' }} | {{ $bank->kejuruan->concat($bank->kelas->pluck('kejuruan')->filter())->pluck('nama')->filter()->unique()->join(', ') ?: '—' }}</span></dd></div>
                <div><dt class="font-semibold">Satuan Pendidikan</dt><dd><span>:</span><span>{{ $identity?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU' }}</span></dd></div>
                <div><dt class="font-semibold">Pembuat Soal</dt><dd><span>:</span><span>{{ $bank->guru->nama }}</span></dd></div>
            </dl>
        </div>
    </header>

    @if (! $printMode && request()->boolean('tambah'))
    <section id="tambah-soal" class="question-no-print mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
            <h3 class="font-bold">Tambah Soal</h3>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('portal.question-banks.questions.create', $bank->id) }}" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Buat Soal Manual</a>
                <a href="{{ route('portal.ai-generator.index', ['bank' => $bank->id]) }}" class="rounded-lg border border-blue-200 px-4 py-2.5 text-sm font-semibold text-blue-700 hover:bg-blue-50">Buat Soal (AI)</a>
            </div>
        </div>
        <div class="question-import-grid">
            <section aria-labelledby="import-excel-title" class="min-w-0 rounded-xl border border-slate-200 p-4">
                <div>
                    <h4 id="import-excel-title" class="font-bold">Impor dari Excel 2010</h4>
                    <p class="mt-1 text-xs text-slate-500">Isi sheet yang diperlukan. Maksimal 500 soal. Pakai No Soal yang sama untuk memperbarui soal pada tipe yang sama. Kunci PG berupa huruf A–E, dan kunci PG Kompleks dipisah dengan |.</p>
                    <a href="{{ route('portal.question-banks.questions.template', $bank->id) }}" class="mt-2 inline-flex font-semibold text-blue-700 hover:underline">Unduh Template Soal</a>
                </div>
                <form action="{{ route('portal.question-banks.questions.import', $bank->id) }}" method="POST" enctype="multipart/form-data" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label for="file_soal" class="mb-1 block text-xs font-semibold">File Excel/CSV</label>
                        <input id="file_soal" name="file" type="file" accept=".xlsx,.csv" required class="block w-full rounded-lg border border-slate-300 p-2 text-xs">
                    </div>
                    <div>
                        <label for="media_zip" class="mb-1 block text-xs font-semibold">ZIP Media (opsional)</label>
                        <input id="media_zip" name="media_zip" type="file" accept=".zip" aria-describedby="media-zip-help" class="block w-full rounded-lg border border-slate-300 p-2 text-xs">
                    </div>
                    <button type="submit" class="shrink-0 whitespace-nowrap rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Impor Soal</button>
                    <p id="media-zip-help" class="w-full text-xs text-slate-500">Isi hanya nama file dan ekstensi di Excel. Masukkan media di root ZIP atau folder media/. Maksimal 20 MB per file dan 50 MB total setelah dibaca.</p>
                </form>
            </section>
            <section aria-labelledby="import-word-title" class="min-w-0 rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <h4 id="import-word-title" class="font-bold">Impor Pilihan Ganda dari Word</h4>
                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">Tahap Uji Coba</span>
                </div>
                <p class="mt-1 text-xs text-slate-500">Gunakan template sesuai jumlah opsi bank. Sisipkan rumus dengan Equation dan gambar PNG/JPEG secara sebaris. Periksa pratinjau sebelum menambahkan soal.</p>
                <a href="{{ route('portal.question-banks.questions.word.template', $bank->id) }}" class="mt-2 inline-flex text-sm font-semibold text-blue-700 hover:underline">Unduh Template Word</a>
                @error('word_file')
                    <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
                <form action="{{ route('portal.question-banks.questions.word.preview', $bank->id) }}" method="POST" enctype="multipart/form-data" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label for="word_file" class="mb-1 block text-xs font-semibold">File Word (.docx)</label>
                        <input id="word_file" name="word_file" type="file" accept=".docx" required class="block w-full rounded-lg border border-slate-300 p-2 text-xs">
                    </div>
                    <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Pratinjau Word</button>
                </form>
            </section>
        </div>
    </section>
    @endif

    <div class="space-y-4">
        @php
            $questionNumber = $questions->firstItem() ?? 1;
        @endphp
        @forelse ($questions->getCollection()->groupBy('tipe_soal') as $type => $group)
            <section class="question-type-card space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="tipe-{{ $type }}">
                <h3 id="tipe-{{ $type }}" class="question-section-title text-lg font-bold">{{ chr(65 + ($typeSections[$type] ?? 0)) }}. Soal {{ $type === 'PG_KOMPLEKS' ? 'Pilihan Ganda Kompleks' : ($tipeSoal[$type] ?? $type) }}</h3>
            @foreach ($group as $question)
            @php
                $options = $question->opsi_json ?? [];
            @endphp
            <article class="question-sheet-item {{ $printWithAnswers ? '' : 'question-sheet-item-without-key' }} py-2">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 flex-1 items-start gap-2">
                        <span class="shrink-0 font-bold">{{ $questionNumber++ }}.</span>
                        @if ($question->is_draft)
                            <span class="shrink-0 font-semibold text-amber-800">Draf</span>
                        @endif
                        <div class="prose prose-sm min-w-0 max-w-none text-slate-800" dir="auto">@if (! empty($options['word_question']))
                                <x-word-question-content :parts="$options['word_question']" :bank-id="$bank->id" />
                            @else
                                {!! $question->pertanyaan_html !!}
                            @endif</div>
                    </div>
                    @unless ($printMode)
                    <div class="question-no-print flex items-center gap-3">
                        @if ($question->jawaban_peserta_count > 0)
                            <span class="text-xs font-medium text-slate-500">Terkunci: ada jawaban peserta</span>
                        @else
                            <a href="{{ route('portal.question-banks.questions.edit', [$bank->id, $question->id]) }}" class="font-semibold text-blue-700 hover:underline">Edit</a>
                            <form action="{{ route('portal.question-banks.questions.destroy', [$bank->id, $question->id]) }}" method="POST" onsubmit="return confirm('Hapus butir soal ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="font-semibold text-red-700 hover:underline">Hapus</button>
                            </form>
                        @endif
                    </div>
                    @endunless
                </div>

                @foreach ($question->media_json['soal'] ?? [] as $name)
                    <div class="mt-2"><x-question-media :media="\App\Services\BankSoalMedia::resolve($bank->id, $name)" :eager="$printMode" show-missing print-notice /></div>
                @endforeach
                @if ($question->gambar_soal_path)
                    <img src="{{ asset('storage/'.$question->gambar_soal_path) }}" alt="Gambar soal" class="mt-3 max-h-64 rounded-lg border border-slate-200 object-contain">
                @endif

                @if (in_array($question->tipe_soal, ['PG', 'PG_KOMPLEKS'], true))
                    <div class="question-options mt-2 grid gap-2">
                        @foreach (($options['options'] ?? []) as $index => $option)
                            <div class="flex items-start gap-2 text-sm text-slate-700">
                                <span class="font-mono font-bold">{{ chr(65 + $index) }}.</span>
                                <div class="min-w-0 flex-1 space-y-1">
                                    @if (! empty($option['word_content']))
                                        <x-word-question-content :parts="$option['word_content']" :bank-id="$bank->id" />
                                    @elseif (($option['teks'] ?? '') !== '')
                                        <span class="block">{{ $option['teks'] }}</span>
                                    @endif
                                    @if (! empty($option['gambar_path']))
                                        <img src="{{ asset('storage/'.$option['gambar_path']) }}" alt="Gambar opsi {{ chr(65 + $index) }}" class="block max-h-36 max-w-full rounded border border-slate-200 object-contain">
                                    @endif
                                    <x-question-media :media="\App\Services\BankSoalMedia::resolve($bank->id, $question->media_json['opsi'][$index] ?? null)" :eager="$printMode" show-missing print-notice />
                                </div>
                            </div>
                        @endforeach
                    </div>
                @elseif ($question->tipe_soal === 'BENAR_SALAH')
                    <div class="question-options mt-2 space-y-1">
                        @foreach (($options['statements'] ?? []) as $index => $statement)
                            <div class="question-statement flex items-start justify-between gap-3 px-1 py-1 text-sm">
                                <span>{{ $statement['teks'] ?? '' }}</span>
                                @unless ($printWithAnswers)
                                    <span class="question-print-only">[ ] Benar &nbsp; [ ] Salah</span>
                                @endunless
                            </div>
                        @endforeach
                    </div>
                @elseif ($question->tipe_soal === 'MENJODOHKAN')
                    <div class="question-options mt-2 grid gap-3 sm:grid-cols-2">
                        <ul class="space-y-2">
                            @foreach (($options['kiri'] ?? []) as $left)
                                <li class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm">{{ $left }}</li>
                            @endforeach
                        </ul>
                        <ul class="space-y-2">
                            @foreach (collect($options['kanan'] ?? [])->sort(SORT_NATURAL | SORT_FLAG_CASE) as $right)
                                <li class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm">{{ $right }}</li>
                            @endforeach
                        </ul>
                    </div>
                @elseif (! $printWithAnswers && in_array($question->tipe_soal, ['ISIAN_SINGKAT', 'ESAI'], true))
                    <div class="question-print-only">
                        @for ($line = 0; $line < ($question->tipe_soal === 'ESAI' ? 4 : 1); $line++)
                            <div class="question-answer-line"></div>
                        @endfor
                    </div>
                @endif
                @if ($printWithAnswers)
                    @include('bank-soal.questions.print-answer')
                @endif
            </article>
            @endforeach
            </section>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Belum ada butir soal di bank ini.
            </div>
        @endforelse
    </div>

    @if ($questions->hasPages())
        <div class="question-no-print mt-5 rounded-xl border border-slate-200 bg-white px-4 py-3">{{ $questions->links() }}</div>
    @endif
    @if ($printMode && $questions->isNotEmpty())
        <script>
            const printQuestionSheet = async () => {
                const images = [...document.querySelectorAll('.question-sheet-header img, .question-sheet-item img')];
                const results = await Promise.allSettled(images.map(async (image) => {
                    await image.decode();
                    if (!image.naturalWidth) throw new Error('Gambar tidak dapat dibaca');
                }));
                const failed = results.filter((result) => result.status === 'rejected').length;
                if (failed && !window.confirm(`${failed} gambar gagal dimuat. Lanjut cetak tanpa gambar tersebut?`)) return;
                window.focus();
                window.print();
            };
            document.querySelector('[data-reprint]').addEventListener('click', printQuestionSheet);
            window.addEventListener('load', printQuestionSheet, { once: true });
        </script>
    @elseif ($hasPrintableQuestions)
        <iframe class="question-print-frame question-no-print" title="Naskah cetak soal" tabindex="-1" aria-hidden="true"></iframe>
        <script>
            (() => {
                const frame = document.querySelector('.question-print-frame');
                document.querySelectorAll('[data-print-question-sheet]').forEach((link) => {
                    link.addEventListener('click', (event) => {
                        event.preventDefault();
                        frame.src = link.href;
                    });
                });
            })();
        </script>
    @endif
@endsection
