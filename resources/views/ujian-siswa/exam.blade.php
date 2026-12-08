@extends('layouts.portal')

@section('title', 'Mengerjakan Ujian')

@push('head')
    <style>
        #portal-sidebar, #portal-header, #portal-backdrop { display: none !important; }
        #portal-content { max-width: none; }
        .exam-toolbar { position: relative; display: grid; justify-items: center; text-align: center; }
        .exam-toolbar-controls { display: flex; align-items: center; gap: .375rem; }
        .exam-navigation-panel { position: absolute; z-index: 20; inset: calc(100% + .375rem) 0 auto; max-height: 55vh; overflow-y: auto; }
        #exam-question-content { -webkit-user-select: none; user-select: none; }
        #exam-question-content input[type="text"],
        #exam-question-content textarea { -webkit-user-select: text; user-select: text; }
    </style>
@endpush

@section('content')
    @php
        $question = $questions[$currentIndex];
        $questionData = $questionsForView[$currentIndex];
        $storedAnswer = $answersForView[$question->id]['jawaban'] ?? null;
        $isRagu = (bool) ($answersForView[$question->id]['is_ragu'] ?? false);
        $deadlineEpoch = $deadline->timestamp;
        $minimalSelesaiEpoch = $minimalSelesaiPada->timestamp;
    @endphp

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div id="exam-page"
        data-heartbeat-url="{{ route('portal.student-exams.heartbeat', $attempt) }}"
        data-answer-url="{{ route('portal.student-exams.answer.save', $attempt) }}"
        data-focus-start-url="{{ route('portal.student-exams.focus.start', $attempt) }}"
        data-focus-check-url="{{ route('portal.student-exams.focus.check', $attempt) }}"
        data-submit-url="{{ route('portal.student-exams.submit', $attempt) }}"
        data-room-url="{{ route('portal.student-exams.index') }}"
        data-deadline="{{ $deadlineEpoch }}"
        data-minimum-finish="{{ $minimalSelesaiEpoch }}"
        data-server-now="{{ now()->timestamp }}"
        data-focus-limit="{{ $focusLimitSeconds }}">
        <div class="exam-toolbar mb-4 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-blue-700">{{ $attempt->jadwal->bankSoal->kode_bank }} · {{ $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel }}</p>
                <p id="save-status" role="status" class="mt-1 text-xs font-medium text-slate-500">Autosave aktif</p>
            </div>
            <div class="exam-toolbar-controls">
                <button id="exam-fullscreen" type="button" hidden class="rounded-lg border border-slate-300 px-2 py-2 text-xs font-semibold hover:bg-slate-50 sm:text-sm">Layar Penuh</button>
                <time id="exam-countdown" aria-label="Waktu tersisa" class="rounded-xl bg-slate-900 px-2 py-2 font-mono text-sm font-extrabold text-amber-300 sm:text-lg">--:--</time>
                <details>
                    <summary class="cursor-pointer rounded-lg border border-slate-300 px-2 py-2 text-xs font-bold text-slate-900 hover:bg-slate-50 sm:text-sm">Navigasi Soal</summary>
                    <div class="exam-navigation-panel space-y-4 text-left rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div class="grid grid-cols-5 gap-2 sm:grid-cols-10">
                            @foreach ($questionsForView as $index => $item)
                                @php
                                    $itemAnswer = $answersForView[$item['id']]['jawaban'] ?? null;
                                    $hasAnswer = $itemAnswer !== null && $itemAnswer !== '' && $itemAnswer !== [];
                                    $flagged = (bool) ($answersForView[$item['id']]['is_ragu'] ?? false);
                                @endphp
                                <a href="{{ route('portal.student-exams.show', $attempt).'?soal='.($index + 1) }}" data-navigate-question @if ($index === $currentIndex) aria-current="step" @endif
                                    class="flex h-10 items-center justify-center rounded-lg border font-mono text-xs font-bold {{ $index === $currentIndex ? 'border-blue-700 bg-blue-600 text-white ring-2 ring-blue-200' : ($flagged ? 'border-amber-400 bg-amber-100 text-amber-900' : ($hasAnswer ? 'border-emerald-700 bg-emerald-600 text-white' : 'border-slate-200 bg-slate-100 text-slate-700')) }}">
                                    {{ $index + 1 }}
                                </a>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3 text-[11px] text-slate-600">
                            <span><i class="mr-1 inline-block h-3 w-3 rounded bg-emerald-600"></i>Terjawab</span>
                            <span><i class="mr-1 inline-block h-3 w-3 rounded bg-amber-400"></i>Ragu</span>
                            <span><i class="mr-1 inline-block h-3 w-3 rounded bg-slate-200"></i>Kosong</span>
                        </div>
                        <button id="submit-exam-side" type="button" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">Selesai &amp; Kumpulkan</button>
                    </div>
                </details>
            </div>
        </div>

        <p id="exam-submit-feedback" role="alert" tabindex="-1" hidden class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800"></p>

        <div class="min-w-0">
            <section class="flex min-h-110 min-w-0 flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div id="exam-question-content">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                        <div class="flex items-center gap-2">
                            <span class="rounded-lg bg-slate-900 px-2.5 py-1 font-mono text-xs font-bold text-white">Soal {{ $currentIndex + 1 }} / {{ $questions->count() }}</span>
                            <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">{{ str_replace('_', ' ', $question->tipe_soal) }}</span>
                        </div>
                    </div>

                    <div class="mb-4 text-base font-medium leading-relaxed text-slate-900">@if (! empty($question->opsi_json['word_question']))
                            <x-word-question-content :parts="$question->opsi_json['word_question']" :bank-id="$question->bank_soal_id" />
                        @else
                            {!! $question->pertanyaan_html !!}
                        @endif</div>
                    @foreach ($questionData['media'] as $media)
                        <div class="mb-3"><x-question-media :media="$media" /></div>
                    @endforeach
                    @if ($questionData['gambar_url'])
                        <img src="{{ $questionData['gambar_url'] }}" alt="Gambar soal" class="mb-5 max-h-60 rounded-xl border border-slate-200 object-contain">
                    @endif

                    <form id="answer-form" data-question-id="{{ $question->id }}" data-type="{{ $question->tipe_soal }}" class="space-y-3">
                        @if ($question->tipe_soal === 'PG')
                            @foreach ($questionData['opsi'] as $option)
                                @php
                                    $selected = (is_int($storedAnswer) || is_string($storedAnswer))
                                        && (string) $storedAnswer === (string) $option['index'];
                                @endphp
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition hover:bg-slate-50 {{ $selected ? 'border-blue-600 bg-blue-50/60' : 'border-slate-200' }}">
                                    <input type="radio" name="jawaban" value="{{ $option['index'] }}" @checked($selected) class="mt-0.5 text-blue-600">
                                    <span class="flex-1 space-y-2 text-sm text-slate-800">
                                        @if ($option['word_content'])
                                            <x-word-question-content :parts="$option['word_content']" :bank-id="$question->bank_soal_id" />
                                        @else
                                            <span class="block">{{ $option['teks'] !== '' ? $option['teks'] : 'Opsi '.chr(65 + $option['index']) }}</span>
                                        @endif
                                        @if ($option['gambar_url'])
                                            <img src="{{ $option['gambar_url'] }}" alt="Gambar opsi" class="max-h-36 rounded-lg border border-slate-200 object-contain">
                                        @endif
                                        <x-question-media :media="$option['media']" />
                                    </span>
                                </label>
                            @endforeach
                        @elseif ($question->tipe_soal === 'PG_KOMPLEKS')
                            @foreach ($questionData['opsi'] as $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition hover:bg-slate-50 {{ is_array($storedAnswer) && in_array($option['index'], $storedAnswer, true) ? 'border-blue-600 bg-blue-50/60' : 'border-slate-200' }}">
                                    <input type="checkbox" name="jawaban[]" value="{{ $option['index'] }}" @checked(is_array($storedAnswer) && in_array($option['index'], $storedAnswer, true)) class="mt-0.5 rounded text-blue-600">
                                    <span class="flex-1 space-y-2 text-sm text-slate-800">
                                        <span class="block">{{ $option['teks'] !== '' ? $option['teks'] : 'Opsi '.chr(65 + $option['index']) }}</span>
                                        @if ($option['gambar_url'])
                                            <img src="{{ $option['gambar_url'] }}" alt="Gambar opsi" class="max-h-36 rounded-lg border border-slate-200 object-contain">
                                        @endif
                                        <x-question-media :media="$option['media']" />
                                    </span>
                                </label>
                            @endforeach
                        @elseif ($question->tipe_soal === 'BENAR_SALAH')
                            @foreach ($questionData['pernyataan'] as $index => $statement)
                                <div class="flex flex-col justify-between gap-3 rounded-xl border border-slate-200 p-3.5 sm:flex-row sm:items-center">
                                    <span class="flex-1 text-sm text-slate-800">{{ $statement['teks'] }}</span>
                                    <select name="jawaban[{{ $index }}]" data-bs-index="{{ $index }}" class="min-w-36 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                        <option value="">Pilih Benar/Salah</option>
                                        <option value="true" @selected(is_array($storedAnswer) && ($storedAnswer[$index] ?? null) === true)>Benar</option>
                                        <option value="false" @selected(is_array($storedAnswer) && array_key_exists($index, $storedAnswer) && $storedAnswer[$index] === false)>Salah</option>
                                    </select>
                                </div>
                            @endforeach
                        @elseif ($question->tipe_soal === 'MENJODOHKAN')
                            @foreach ($questionData['kiri'] as $index => $left)
                                <div class="flex flex-col justify-between gap-3 rounded-xl border border-slate-200 p-3.5 sm:flex-row sm:items-center">
                                    <span class="font-semibold text-sm text-slate-800">{{ $left }}</span>
                                    <select name="jawaban[{{ $index }}]" data-match-index="{{ $index }}" class="min-w-48 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                        <option value="">Pilih pasangan</option>
                                        @foreach ($questionData['kanan'] as $right)
                                            <option value="{{ $right['index'] }}" @selected(is_array($storedAnswer) && ($storedAnswer[$index] ?? null) === $right['index'])>{{ $right['teks'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        @elseif ($question->tipe_soal === 'ISIAN_SINGKAT')
                            <input name="jawaban" type="text" maxlength="2000" value="{{ is_string($storedAnswer) ? $storedAnswer : '' }}" placeholder="Ketik jawaban singkat Anda"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @elseif ($question->tipe_soal === 'ESAI')
                            <textarea name="jawaban" rows="7" maxlength="10000" placeholder="Tuliskan jawaban Anda dengan jelas"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm leading-relaxed focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ is_string($storedAnswer) ? $storedAnswer : '' }}</textarea>
                        @endif

                    </form>
                </div>

                <div class="mt-6 space-y-3 border-t border-slate-100 pt-5">
                    <div class="grid grid-cols-3 items-stretch gap-1.5 text-center text-xs font-semibold sm:gap-3 sm:text-sm">
                        <a href="{{ route('portal.student-exams.show', $attempt).'?soal='.max(1, $currentIndex) }}" data-navigate-question
                            @if ($currentIndex === 0) aria-disabled="true" @endif
                            class="flex items-center justify-center rounded-xl border border-slate-300 px-1 py-2.5 text-slate-700 hover:bg-slate-50 {{ $currentIndex === 0 ? 'pointer-events-none opacity-40' : '' }}">Sebelumnya</a>
                        <label class="flex cursor-pointer items-center justify-center gap-1 rounded-xl border border-amber-200 bg-amber-50 px-1 py-2.5 text-amber-900">
                            <input id="is-ragu" type="checkbox" @checked($isRagu) form="answer-form" class="shrink-0 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                            Ragu-ragu
                        </label>
                        @if ($currentIndex < $questions->count() - 1)
                            <a href="{{ route('portal.student-exams.show', $attempt).'?soal='.($currentIndex + 2) }}" data-navigate-question class="flex items-center justify-center rounded-xl bg-blue-600 px-1 py-2.5 text-white hover:bg-blue-700">Selanjutnya</a>
                        @else
                            <button id="submit-exam" type="button" class="rounded-xl bg-emerald-600 px-1 py-2.5 font-bold text-white hover:bg-emerald-700">Selesai &amp; Kumpulkan</button>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500">Jawaban disimpan otomatis saat berubah. Tunggu status tersimpan sebelum menutup halaman.</p>
                </div>
            </section>
        </div>
    </div>

    <script>
        (() => {
            const page = document.getElementById('exam-page');
            const form = document.getElementById('answer-form');
            const questionContent = document.getElementById('exam-question-content');
            const writtenAnswer = 'input[type="text"][name="jawaban"], textarea[name="jawaban"]';

            const preventCopyOutsideAnswer = (event) => {
                if (!(event.target instanceof Element && event.target.closest(writtenAnswer))) {
                    event.preventDefault();
                }
            };

            document.addEventListener('copy', preventCopyOutsideAnswer);
            document.addEventListener('cut', preventCopyOutsideAnswer);
            questionContent.addEventListener('contextmenu', preventCopyOutsideAnswer);
            questionContent.addEventListener('dragstart', preventCopyOutsideAnswer);

            const status = document.getElementById('save-status');
            const countdown = document.getElementById('exam-countdown');
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const serverNow = Number(page.dataset.serverNow);
            const pageLoadedAt = performance.now();
            let savePromise = null;
            let saveTimer = null;
            let retryDelay = 2000;
            let lastHeartbeatAt = performance.now();
            let focusTimer = null;
            let hiddenSince = null;
            let focusPromise = Promise.resolve();
            let submitting = false;

            const fullscreenButton = document.getElementById('exam-fullscreen');
            if (document.fullscreenEnabled && document.documentElement.requestFullscreen) {
                fullscreenButton.hidden = false;
                fullscreenButton.addEventListener('click', async () => {
                    try {
                        if (document.fullscreenElement) {
                            await document.exitFullscreen();
                        } else {
                            await document.documentElement.requestFullscreen();
                        }
                    } catch (error) {
                        setStatus('Layar penuh tidak tersedia di browser ini. Ujian tetap bisa dilanjutkan.', true);
                    }
                });
                document.addEventListener('fullscreenchange', () => {
                    fullscreenButton.textContent = document.fullscreenElement ? 'Keluar Layar Penuh' : 'Layar Penuh';
                });
            }

            const elapsedSeconds = () => Math.floor((performance.now() - pageLoadedAt) / 1000);
            const serverTime = () => serverNow + elapsedSeconds();
            const remainingSeconds = (epoch) => Math.max(0, Number(epoch) - serverTime());
            const formatTime = (seconds) => {
                const minutes = Math.floor(seconds / 60);
                const remainder = Math.floor(seconds % 60);
                return `${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
            };
            const setStatus = (message, isError = false) => {
                status.textContent = message;
                status.className = `mt-1 text-xs font-medium ${isError ? 'text-red-700' : 'text-emerald-700'}`;
            };
            const collectAnswer = () => {
                const type = form.dataset.type;
                if (type === 'PG') {
                    const selected = form.querySelector('input[name="jawaban"]:checked');
                    return selected ? Number(selected.value) : null;
                }
                if (type === 'PG_KOMPLEKS') {
                    return Array.from(form.querySelectorAll('input[name="jawaban[]"]:checked')).map((input) => Number(input.value));
                }
                if (type === 'BENAR_SALAH') {
                    return Array.from(form.querySelectorAll('[data-bs-index]')).map((select) => (
                        select.value === '' ? null : select.value === 'true'
                    ));
                }
                if (type === 'MENJODOHKAN') {
                    return Array.from(form.querySelectorAll('[data-match-index]')).map((select) => (
                        select.value === '' ? null : Number(select.value)
                    ));
                }
                const input = form.querySelector('[name="jawaban"]');
                return input ? input.value : null;
            };
            const postJson = async (url, body) => fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            });
            const queueFocusRequest = (callback) => {
                focusPromise = focusPromise.then(callback, callback);
                return focusPromise;
            };
            const followServerState = async (response) => {
                if (response.status === 423) {
                    window.location.reload();
                    return false;
                }
                if (response.status === 409) {
                    window.location.assign(page.dataset.roomUrl);
                    return false;
                }
                if (!response.ok) {
                    let message = 'Jawaban belum tersimpan. Periksa koneksi lalu coba lagi.';
                    try {
                        const body = await response.json();
                        message = body.message || Object.values(body.errors || {}).flat()[0] || message;
                    } catch (error) {
                        message = `${message} (${response.status})`;
                    }
                    setStatus(message, true);
                    return false;
                }
                return true;
            };
            const answerSnapshot = () => JSON.stringify({
                butir_soal_id: Number(form.dataset.questionId),
                jawaban: collectAnswer(),
                is_ragu: document.getElementById('is-ragu').checked
            });
            let savedSnapshot = answerSnapshot();

            const retrySave = () => {
                window.clearTimeout(saveTimer);
                saveTimer = window.setTimeout(saveCurrent, retryDelay);
                retryDelay = Math.min(retryDelay * 2, 30000);
            };
            const saveCurrent = () => {
                window.clearTimeout(saveTimer);
                if (savePromise) return savePromise;
                if (answerSnapshot() === savedSnapshot) return Promise.resolve(true);

                savePromise = (async () => {
                    let snapshot = answerSnapshot();
                    while (snapshot !== savedSnapshot) {
                        const response = await postJson(page.dataset.answerUrl, JSON.parse(snapshot));
                        if (!await followServerState(response)) {
                            savedSnapshot = null;
                            if (response.status >= 500 || response.status === 429) retrySave();
                            return false;
                        }

                        const saved = await response.json();
                        savedSnapshot = snapshot;
                        retryDelay = 2000;
                        lastHeartbeatAt = performance.now();
                        snapshot = answerSnapshot();
                        if (snapshot === savedSnapshot) {
                            setStatus(`Tersimpan ${new Date(saved.saved_at).toLocaleTimeString('id-ID')}`);
                        }
                    }
                    return true;
                })().catch(() => {
                    savedSnapshot = null;
                    setStatus('Jawaban belum tersimpan. Sistem akan mencoba lagi.', true);
                    retrySave();
                    return false;
                }).finally(() => {
                    savePromise = null;
                });
                return savePromise;
            };
            const scheduleSave = () => {
                if (!savePromise && answerSnapshot() === savedSnapshot) {
                    window.clearTimeout(saveTimer);
                    setStatus('Jawaban tidak berubah.');
                    return;
                }
                setStatus('Jawaban belum tersimpan.', true);
                window.clearTimeout(saveTimer);
                saveTimer = window.setTimeout(saveCurrent, 700);
            };
            form.addEventListener('input', scheduleSave);
            form.addEventListener('change', scheduleSave);
            if (!form.contains(document.getElementById('is-ragu'))) {
                document.getElementById('is-ragu').addEventListener('change', scheduleSave);
            }

            const heartbeatInterval = 60000;
            window.setInterval(async () => {
                if (savePromise || submitting || document.hidden || remainingSeconds(page.dataset.deadline) === 0
                    || performance.now() - lastHeartbeatAt < heartbeatInterval) return;

                lastHeartbeatAt = performance.now();
                try {
                    const response = await postJson(page.dataset.heartbeatUrl, {});
                    if (response.status === 423 || response.status === 409) {
                        await followServerState(response);
                    }
                } catch {
                    // Retry the heartbeat on the next interval.
                }
            }, heartbeatInterval);

            document.querySelectorAll('[data-navigate-question]').forEach((link) => {
                link.addEventListener('click', async (event) => {
                    event.preventDefault();
                    if (await saveCurrent()) {
                        window.location.assign(link.href);
                    }
                });
            });

            const submitExam = async (deadlineReached = false) => {
                if (submitting) return;
                submitting = true;
                const feedback = document.getElementById('exam-submit-feedback');
                feedback.hidden = true;
                if (!deadlineReached && !await saveCurrent()) {
                    submitting = false;
                    return;
                }
                try {
                    const response = await postJson(page.dataset.submitUrl, {});
                    if (response.status === 423 || response.status === 409) {
                        await followServerState(response);
                        submitting = false;
                        return;
                    }
                    if (!response.ok) {
                        if (response.status === 422) {
                            const body = await response.clone().json().catch(() => null);
                            if (body?.errors?.ragu?.[0]) {
                                feedback.textContent = body.errors.ragu[0];
                                feedback.hidden = false;
                                feedback.focus();
                                submitting = false;
                                return;
                            }
                        }
                        await followServerState(response);
                        submitting = false;
                        return;
                    }
                    const result = await response.json();
                    window.location.assign(result.redirect);
                } catch (error) {
                    setStatus('Ujian belum berhasil dikumpulkan. Periksa koneksi lalu coba kembali.', true);
                    submitting = false;
                }
            };
            document.getElementById('submit-exam')?.addEventListener('click', () => {
                if (window.confirm('Kumpulkan ujian sekarang? Jawaban tidak dapat diubah setelah dikumpulkan.')) submitExam();
            });
            document.getElementById('submit-exam-side')?.addEventListener('click', () => {
                if (window.confirm('Kumpulkan ujian sekarang? Jawaban tidak dapat diubah setelah dikumpulkan.')) submitExam();
            });

            const checkFocus = async (reason, cycle) => {
                if (reason === 'timer' && (!document.hidden || hiddenSince !== cycle)) return;
                try {
                    const response = await postJson(page.dataset.focusCheckUrl, reason === 'return'
                        ? { reason, hidden_ms: cycle }
                        : { reason });
                    if (response.status === 423 || response.status === 409) {
                        await followServerState(response);
                        return;
                    }
                    if (!response.ok) {
                        setStatus('Status fokus belum dapat diverifikasi. Jangan tinggalkan halaman ujian.', true);
                        return;
                    }
                    const result = await response.json();
                    if (result.status === 'warning' && document.hidden && hiddenSince === cycle) {
                        focusTimer = window.setTimeout(() => queueFocusRequest(() => checkFocus('timer', cycle)), Math.max(250, result.seconds_remaining * 1000));
                    }
                    if (reason === 'return' && result.status === 'active') {
                        setStatus('Fokus kembali · sesi tetap aktif.');
                    }
                } catch (error) {
                    setStatus('Status fokus tidak dapat dikirim. Pastikan koneksi tetap aktif.', true);
                }
            };
            document.addEventListener('visibilitychange', () => {
                window.clearTimeout(focusTimer);
                if (document.hidden) {
                    const cycle = hiddenSince = performance.now();
                    focusTimer = window.setTimeout(() => queueFocusRequest(async () => {
                      if (!document.hidden || hiddenSince !== cycle) return;
                      try {
                        const response = await postJson(page.dataset.focusStartUrl, {});
                        if (response.status === 423 || response.status === 409) {
                            await followServerState(response);
                            return;
                        }
                        if (!response.ok) {
                            setStatus('Peringatan fokus tidak dapat dicatat. Periksa koneksi.', true);
                            return;
                        }
                        const result = await response.json();
                        if (document.hidden && hiddenSince === cycle) {
                            focusTimer = window.setTimeout(() => queueFocusRequest(() => checkFocus('timer', cycle)), result.seconds * 1000);
                        }
                      } catch (error) {
                        setStatus('Peringatan fokus gagal dikirim. Periksa koneksi.', true);
                      }
                    }), 350);
                } else {
                    if (hiddenSince === null) return;
                    const duration = Math.min(86400000, Math.max(0, Math.floor(performance.now() - hiddenSince)));
                    hiddenSince = null;
                    queueFocusRequest(() => checkFocus('return', duration));
                }
            });

            const tick = () => {
                const remaining = remainingSeconds(page.dataset.deadline);
                countdown.textContent = formatTime(remaining);
                if (remaining <= 300) countdown.classList.add('text-red-400', 'animate-pulse');
                const wait = remainingSeconds(page.dataset.minimumFinish);
                const submitButtons = [document.getElementById('submit-exam'), document.getElementById('submit-exam-side')].filter(Boolean);
                if (wait > 0) {
                    submitButtons.forEach((button) => {
                        button.disabled = true;
                        button.title = `Tombol aktif dalam ${formatTime(wait)}`;
                        button.classList.add('cursor-not-allowed', 'opacity-50');
                    });
                } else {
                    submitButtons.forEach((button) => {
                        button.disabled = false;
                        button.title = '';
                        button.classList.remove('cursor-not-allowed', 'opacity-50');
                    });
                }
                if (remaining <= 0) submitExam(true);
            };
            tick();
            window.setInterval(tick, 1000);
        })();
    </script>
@endsection
