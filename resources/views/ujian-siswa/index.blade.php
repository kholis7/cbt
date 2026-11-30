@extends('layouts.portal')

@section('title', 'Ruang Ujian')

@push('head')
    <style>
        #exam-fullscreen-shell:not([hidden]) { position: fixed; inset: 0; z-index: 100; display: grid; grid-template-rows: auto minmax(0, 1fr); background: white; }
        #exam-fullscreen-shell iframe { grid-row: 2; width: 100%; height: 100%; border: 0; background: white; }
        #exam-fullscreen-shell [data-restore-fullscreen] { padding: .5rem; font-weight: 600; cursor: pointer; }
        #exam-fullscreen-shell:fullscreen [data-restore-fullscreen] { display: none; }
    </style>
@endpush

@section('content')
    <div id="exam-launch-error" role="alert" hidden class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"></div>
    @if (session('status'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div data-exam-room-errors role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="mb-6 rounded-2xl bg-slate-900 p-5 text-white shadow-sm sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-extrabold">Ruang Ujian</h1>
                <p class="mt-1 text-sm text-slate-300">Jadwal ujian hari ini ({{ \Illuminate\Support\Carbon::parse($today)->format('d/m/Y') }}) dan ujian yang sudah diselesaikan.</p>
            </div>
            <p class="max-w-md rounded-xl border border-slate-700 bg-slate-800 px-4 py-3 text-xs leading-relaxed text-slate-300">
                Token tidak ditampilkan di halaman ini. Minta Global Token kepada Pengawas Ruang saat akan memulai ujian.
            </p>
        </div>
    </section>

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($attempts as $attempt)
            @php
                $schedule = $attempt->jadwal;
                $now = now();
                $alreadyStarted = (bool) $attempt->mulai_pada;
                $completed = $attempt->status === 'Selesai';
                $missed = ! $alreadyStarted && $now->gte($schedule->waktu_selesai);
                $availableNow = $schedule->status_aktif && $now->gte($schedule->waktu_mulai) && $now->lt($schedule->waktu_selesai);
                $shownQuestionCount = is_array($schedule->bankSoal->komposisi_json) && $schedule->bankSoal->komposisi_json !== []
                    ? array_sum(array_map(fn ($item) => (int) ($item['shown'] ?? 0), $schedule->bankSoal->komposisi_json))
                    : $schedule->bankSoal->butir_soal_count;
                $questionCount = is_array($attempt->soal_terpilih_json)
                    ? count($attempt->soal_terpilih_json)
                    : $shownQuestionCount;
                $status = $completed ? 'Selesai'
                    : ($attempt->status === 'Terkunci' ? 'Terkunci'
                        : ($missed ? 'Terlewat'
                            : ($alreadyStarted && $now->gte($schedule->waktu_selesai) ? 'Waktu Habis'
                                : ($availableNow ? ($alreadyStarted ? 'Mengerjakan' : 'Aktif') : 'Terjadwal'))));
                $statusStyle = match ($status) {
                    'Selesai' => 'bg-emerald-100 text-emerald-800',
                    'Terlewat', 'Waktu Habis', 'Terkunci' => 'bg-red-100 text-red-800',
                    'Aktif', 'Mengerjakan' => 'bg-blue-100 text-blue-800',
                    default => 'bg-slate-100 text-slate-700',
                };
                $canStart = ! $alreadyStarted && $availableNow && $questionCount > 0;
            @endphp
            <article class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <span class="rounded bg-slate-100 px-2 py-1 font-mono text-xs font-bold text-slate-700">{{ $schedule->bankSoal->kode_bank }}</span>
                        <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $statusStyle }}">{{ $status }}</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-900">{{ $schedule->bankSoal->mataPelajaran->nama_mapel }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $schedule->jenisUjian->nama }} · {{ $schedule->sesi->nama_sesi }}</p>
                    <p class="mt-2 text-xs text-slate-600">
                        {{ $schedule->waktu_mulai->format('d/m/Y H:i') }}–{{ $schedule->waktu_selesai->format('H:i') }}
                        · {{ $schedule->lama_menit }} menit · {{ $questionCount }} soal
                    </p>
                    @if ($attempt->status === 'Terkunci')
                        <p class="mt-2 text-xs font-semibold text-red-700">Sesi terkunci. Hubungi Pengawas Ruang untuk membuka kunci.</p>
                    @elseif ($attempt->status === 'Mengerjakan' && $attempt->jawaban_count > 0)
                        <p class="mt-2 text-xs text-slate-500">{{ $attempt->jawaban_count }} jawaban tersimpan.</p>
                    @endif
                </div>

                @if ($completed)
                    <button type="button" disabled class="w-full cursor-not-allowed rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-400">Selesai Dikerjakan</button>
                @elseif ($attempt->status === 'Terkunci' || $alreadyStarted)
                    <a href="{{ route('portal.student-exams.show', $attempt) }}" @if ($status === 'Mengerjakan') data-resume-fullscreen @endif class="block w-full rounded-xl bg-blue-600 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-blue-700">
                        {{ $attempt->status === 'Terkunci' ? 'Lihat Status Sesi' : ($missed ? 'Tutup Ujian' : 'Lanjutkan Ujian') }}
                    </a>
                @elseif ($missed)
                    <button type="button" disabled class="w-full cursor-not-allowed rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-400">Terlewat (Waktu Habis)</button>
                @elseif ($canStart)
                    <form action="{{ route('portal.student-exams.start', $schedule) }}" method="POST" data-start-fullscreen class="space-y-2">
                        @csrf
                        @if ($schedule->pakai_token)
                            <label for="token-{{ $schedule->id }}" class="block text-xs font-semibold text-slate-600">Token dari Pengawas Ruang</label>
                            <input id="token-{{ $schedule->id }}" name="token" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32" required
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase tracking-widest focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                placeholder="Masukkan token">
                        @endif
                        <button type="submit" class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Mulai Ujian</button>
                    </form>
                @else
                    <button type="button" disabled class="w-full cursor-not-allowed rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-400">
                        {{ $questionCount > 0 ? 'Belum Dibuka' : 'Soal Belum Tersedia' }}
                    </button>
                @endif
            </article>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500 md:col-span-2">
                Tidak ada jadwal ujian untuk hari ini.
            </div>
        @endforelse
    </div>

    <div id="exam-fullscreen-shell" data-room-url="{{ route('portal.student-exams.index') }}" hidden>
        <button type="button" data-restore-fullscreen>Kembali ke Layar Penuh</button>
        <iframe name="cbt-exam-fullscreen" title="Halaman pengerjaan ujian" allow="fullscreen"></iframe>
    </div>
    <script>
        (() => {
            const shell = document.getElementById('exam-fullscreen-shell');
            if (!document.fullscreenEnabled || !shell.requestFullscreen) return;

            const frame = shell.querySelector('iframe');
            const notice = document.getElementById('exam-launch-error');
            const roomUrl = new URL(shell.dataset.roomUrl);
            const roomPath = roomUrl.pathname.replace(/\/$/, '');
            let launching = false;
            let enteredExam = false;
            let launchForm = null;

            const launch = async (navigate, fallback) => {
                if (launching) return;
                launching = true;
                notice.hidden = true;
                shell.hidden = false;
                try {
                    await shell.requestFullscreen();
                } catch {
                    shell.hidden = true;
                    launching = false;
                    fallback();
                    return;
                }
                navigate();
            };

            frame.addEventListener('load', async () => {
                if (shell.hidden) return;
                let url;
                try {
                    url = new URL(frame.contentWindow.location.href);
                } catch {
                    window.location.assign(roomUrl);
                    return;
                }
                if (url.protocol === 'about:') return;
                if (url.origin === roomUrl.origin && url.pathname.startsWith(roomPath + '/sesi/')) {
                    enteredExam = true;
                    launching = false;
                    return;
                }
                if (enteredExam || url.origin !== roomUrl.origin || url.pathname.replace(/\/$/, '') !== roomPath) {
                    window.location.assign(url.origin === roomUrl.origin ? url.href : roomUrl.href);
                    return;
                }

                const error = frame.contentDocument.querySelector('[data-exam-room-errors]');
                notice.textContent = error ? error.innerText.trim() : 'Ujian belum bisa dimulai. Periksa jadwal, soal, atau token, lalu coba lagi.';
                notice.hidden = false;
                if (document.fullscreenElement === shell) {
                    await document.exitFullscreen().catch(() => {});
                }
                shell.hidden = true;
                frame.src = 'about:blank';
                launching = false;
                launchForm?.querySelector('[name="token"]')?.focus();
            });

            document.querySelectorAll('[data-start-fullscreen]').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (launching) return;
                    launchForm = form;
                    launch(() => {
                        form.target = frame.name;
                        HTMLFormElement.prototype.submit.call(form);
                        form.removeAttribute('target');
                    }, () => HTMLFormElement.prototype.submit.call(form));
                });
            });
            document.querySelectorAll('[data-resume-fullscreen]').forEach((link) => {
                link.addEventListener('click', (event) => {
                    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    launch(() => { frame.src = link.href; }, () => window.location.assign(link.href));
                });
            });
            shell.querySelector('[data-restore-fullscreen]').addEventListener('click', () => {
                shell.requestFullscreen().catch(() => {});
            });
        })();
    </script>
@endsection
