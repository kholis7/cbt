<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal CBT') | SMKS YAPIIM INDRAMAYU</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
    @include('layouts.session-history')
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    @php
        $pengguna = auth()->user();
        $identitasSekolah = \App\Models\IdentitasSekolah::query()->first(['nama_sekolah', 'logo_path']);
        $namaSekolah = $identitasSekolah?->nama_sekolah ?: 'SMKS YAPIIM INDRAMAYU';
        $roleLabels = ['admin' => 'Admin / Proktor', 'guru' => 'Guru Mapel', 'siswa' => 'Peserta Didik'];
        $roleLabel = $roleLabels[$pengguna->peran] ?? 'Pengguna';
        $featureHref = fn (string $feature) => route('portal.feature', ['feature' => $feature]);
        $featureActive = fn (string $feature) => request()->routeIs('portal.feature') && request()->route('feature') === $feature;
        $datasetHref = fn (string $dataset) => route('portal.master-data.index', ['dataset' => $dataset]);
        $datasetActive = fn (string $dataset) => request()->route('dataset') === $dataset && request()->routeIs('portal.master-data.*');

        $navigation = [];
        if ($pengguna->peran === 'admin') {
            $navigation = [
                ['type' => 'item', 'label' => 'Dashboard', 'href' => route('portal.home'), 'active' => request()->routeIs('portal.home'), 'icon' => '▦'],
                ['type' => 'group', 'title' => 'Master Data', 'icon' => '◫', 'open' => request()->routeIs('portal.master-data.*'), 'items' => [
                    ['label' => 'Data Siswa', 'href' => route('portal.master-data.pengguna.index', ['peran' => 'siswa']), 'active' => request()->routeIs('portal.master-data.pengguna.*') && request()->route('peran') === 'siswa'],
                    ['label' => 'Data Guru', 'href' => route('portal.master-data.pengguna.index', ['peran' => 'guru']), 'active' => request()->routeIs('portal.master-data.pengguna.*') && request()->route('peran') === 'guru'],
                    ['label' => 'Data Jenis Ujian', 'href' => $datasetHref('jenis-ujian'), 'active' => $datasetActive('jenis-ujian')],
                    ['label' => 'Data Level', 'href' => route('portal.master-data.levels.index'), 'active' => request()->routeIs('portal.master-data.levels.*')],
                    ['label' => 'Data Kelas', 'href' => $datasetHref('kelas'), 'active' => $datasetActive('kelas')],
                    ['label' => 'Data Kejuruan', 'href' => $datasetHref('kejuruan'), 'active' => $datasetActive('kejuruan')],
                    ['label' => 'Data Pelajaran', 'href' => $datasetHref('mata-pelajaran'), 'active' => $datasetActive('mata-pelajaran')],
                    ['label' => 'Data Ruangan', 'href' => $datasetHref('ruangan'), 'active' => $datasetActive('ruangan')],
                    ['label' => 'Data Sesi', 'href' => $datasetHref('sesi'), 'active' => $datasetActive('sesi')],
                    ['label' => 'Import Data Master', 'href' => route('portal.master-data.import.index'), 'active' => request()->routeIs('portal.master-data.import.*')],
                ]],
                ['type' => 'group', 'title' => 'Bank Soal', 'icon' => '▤', 'open' => request()->routeIs('portal.question-banks.*') || request()->routeIs('portal.supporting-files.*'), 'items' => [
                    ['label' => 'Daftar Bank Soal', 'href' => route('portal.question-banks.index'), 'active' => request()->routeIs('portal.question-banks.*')],
                    ['label' => 'File Pendukung', 'href' => route('portal.supporting-files.index'), 'active' => request()->routeIs('portal.supporting-files.*')],
                ]],
                ['type' => 'group', 'title' => 'Operasional Ujian', 'icon' => '◷', 'open' => request()->routeIs('portal.schedules.*') || request()->routeIs('portal.monitoring.*') || $featureActive('monitoring'), 'items' => [
                    ['label' => 'Jadwal & Sesi', 'href' => route('portal.schedules.index'), 'active' => request()->routeIs('portal.schedules.*')],
                    ['label' => 'Monitoring Peserta', 'href' => route('portal.monitoring.index'), 'active' => request()->routeIs('portal.monitoring.*')],
                ]],
                ['type' => 'group', 'title' => 'Evaluasi & Laporan', 'icon' => '▥', 'open' => $featureActive('reports'), 'items' => [
                    ['label' => 'Rekap Nilai', 'href' => route('portal.reports.index'), 'active' => request()->routeIs('portal.reports.*')],
                ]],
                ['type' => 'group', 'title' => 'Cetak', 'icon' => '▣', 'open' => request()->routeIs('portal.print.*'), 'items' => [
                    ['label' => 'Cetak Daftar Hadir', 'href' => route('portal.print.attendance'), 'active' => request()->routeIs('portal.print.attendance')],
                    ['label' => 'Cetak Kartu Peserta Ujian', 'href' => route('portal.print.cards'), 'active' => request()->routeIs('portal.print.cards')],
                ]],
                ['type' => 'item', 'label' => 'Pengumuman', 'href' => route('portal.announcements.index'), 'active' => request()->routeIs('portal.announcements.*'), 'icon' => '◉'],
                ['type' => 'group', 'title' => 'Pengaturan', 'icon' => '⚙', 'open' => request()->routeIs('portal.settings.*'), 'items' => [
                    ['label' => 'Identitas Sekolah', 'href' => route('portal.settings.school-identity.edit'), 'active' => request()->routeIs('portal.settings.school-identity.*')],
                    ['label' => 'Pengaturan Sistem', 'href' => route('portal.settings.system.edit'), 'active' => request()->routeIs('portal.settings.system.*')],
                    ['label' => 'Kosongkan Data', 'href' => route('portal.settings.clear-data.index'), 'active' => request()->routeIs('portal.settings.clear-data.*')],
                ]],
            ];
        } elseif ($pengguna->peran === 'guru') {
            $navigation = [
                ['type' => 'item', 'label' => 'Daftar Bank Soal', 'href' => route('portal.question-banks.index'), 'active' => request()->routeIs('portal.question-banks.*'), 'icon' => '▤'],
                ['type' => 'group', 'title' => 'Perangkat Soal', 'icon' => '◫', 'open' => request()->routeIs('portal.supporting-files.*'), 'items' => [
                    ['label' => 'File Pendukung', 'href' => route('portal.supporting-files.index'), 'active' => request()->routeIs('portal.supporting-files.*')],
                ]],
                ['type' => 'group', 'title' => 'Penilaian', 'icon' => '✓', 'open' => request()->routeIs('portal.teacher-grading.*'), 'items' => [
                    ['label' => 'Koreksi Esai', 'href' => route('portal.teacher-grading.essays.index'), 'active' => request()->routeIs('portal.teacher-grading.essays.*')],
                    ['label' => 'Lihat Nilai', 'href' => route('portal.teacher-grading.grades.index'), 'active' => request()->routeIs('portal.teacher-grading.grades.*')],
                ]],
            ];
        } else {
            $navigation = [
                ['type' => 'item', 'label' => 'Ruang Ujian', 'href' => route('portal.student-exams.index'), 'active' => request()->routeIs('portal.student-exams.*'), 'icon' => '▣'],
                ['type' => 'item', 'label' => 'Hasil Ujian', 'href' => route('portal.student-results.index'), 'active' => request()->routeIs('portal.student-results.*'), 'icon' => '★'],
            ];
        }
    @endphp

    <div id="portal-backdrop" class="fixed inset-0 z-30 hidden bg-slate-950/60 backdrop-blur-sm lg:hidden"></div>
    <div id="portal-shell" class="min-h-screen lg:flex">
        <aside id="portal-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-slate-800 bg-slate-900 text-white transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
            <div class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-800 px-4">
                @if ($identitasSekolah?->logo_path)
                    <img src="{{ asset('storage/'.$identitasSekolah->logo_path) }}" alt="Logo {{ $namaSekolah }}" class="h-9 w-9 shrink-0 rounded-lg bg-white object-contain p-0.5">
                @else
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-sm font-extrabold">YP</div>
                @endif
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold tracking-tight">{{ $namaSekolah }}</p>
                    <p class="truncate text-[11px] text-slate-400">Sistem Ujian Berbasis Komputer</p>
                </div>
                <button id="portal-close-sidebar" type="button" class="ml-auto rounded-lg p-2 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden" aria-label="Tutup navigasi">✕</button>
            </div>

            <nav aria-label="Navigasi utama" class="flex-1 space-y-3 overflow-y-auto p-3">
                @foreach ($navigation as $entry)
                    @if ($entry['type'] === 'item')
                        <a href="{{ $entry['href'] }}" @if ($entry['active']) aria-current="page" @endif
                            class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ $entry['active'] ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-200 hover:bg-slate-800 hover:text-white' }}">
                            <span aria-hidden="true" class="w-4 text-center">{{ $entry['icon'] }}</span>
                            <span class="truncate">{{ $entry['label'] }}</span>
                        </a>
                    @else
                        <details class="group" @if ($entry['open']) open @endif>
                            <summary class="flex cursor-pointer list-none items-center justify-between rounded-xl px-3 py-2.5 text-xs font-bold uppercase tracking-wider text-slate-400 transition hover:bg-slate-800/70 hover:text-white [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3">
                                    <span aria-hidden="true" class="w-4 text-center text-sm">{{ $entry['icon'] }}</span>
                                    <span>{{ $entry['title'] }}</span>
                                </span>
                                <span aria-hidden="true" class="text-sm transition group-open:rotate-90">›</span>
                            </summary>
                            <div class="ml-5 mt-1 space-y-1 border-l border-slate-800 pl-3">
                                @foreach ($entry['items'] as $item)
                                    <a href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif
                                        class="flex items-center rounded-xl px-3 py-2 text-xs font-medium transition sm:text-sm {{ $item['active'] ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span class="truncate">{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endif
                @endforeach
            </nav>

            <div class="shrink-0 border-t border-slate-800 bg-slate-950/40 p-3">
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full rounded-xl border border-slate-700 bg-slate-800 px-3 py-2.5 text-sm font-semibold text-slate-200 transition hover:bg-slate-700">
                        Keluar dari Akun
                    </button>
                </form>
            </div>
        </aside>

        <div id="portal-body" class="flex min-h-screen min-w-0 flex-1 flex-col">
            <header id="portal-header" class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button id="portal-open-sidebar" type="button" class="rounded-lg border border-slate-200 p-2 text-slate-700 hover:bg-slate-100 lg:hidden" aria-label="Buka navigasi" aria-expanded="false">☰</button>
                    <div class="min-w-0">
                        <h1 class="truncate text-sm font-bold sm:text-base">{{ $namaSekolah }}</h1>
                        <p class="hidden text-xs text-slate-500 sm:block">Sistem Ujian Berbasis Komputer Terpadu</p>
                    </div>
                </div>
                <details id="portal-profile-menu" class="group relative shrink-0">
                    <summary class="flex max-w-40 list-none cursor-pointer items-center gap-2 rounded-full p-1 pr-2 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 sm:max-w-56 [&::-webkit-details-marker]:hidden" aria-label="Buka menu pengguna {{ $pengguna->nama }}">
                        <x-user-avatar :user="$pengguna" size="h-9 w-9" />
                        <span class="truncate text-sm font-semibold text-slate-800">{{ $pengguna->nama }}</span>
                    </summary>
                    <div class="absolute right-0 top-full z-50 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                        <div class="flex items-center gap-3 border-b border-slate-100 pb-3">
                            <x-user-avatar :user="$pengguna" size="h-11 w-11" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900">{{ $pengguna->nama }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $roleLabel }} · {{ $pengguna->username }}</p>
                            </div>
                        </div>
                        <div class="space-y-1 pt-3">
                            <a href="{{ route('portal.profile') }}" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">Profil</a>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-red-700 hover:bg-red-50">Keluar</button>
                            </form>
                        </div>
                    </div>
                </details>
            </header>

            <main id="portal-content" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">
                @yield('content')
            </main>
        </div>
    </div>

    <script>
        (() => {
            const sidebar = document.getElementById('portal-sidebar');
            const backdrop = document.getElementById('portal-backdrop');
            const openButton = document.getElementById('portal-open-sidebar');
            const closeButton = document.getElementById('portal-close-sidebar');
            const profileMenu = document.getElementById('portal-profile-menu');

            const closeSidebar = () => {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
                openButton.setAttribute('aria-expanded', 'false');
            };

            openButton.addEventListener('click', () => {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
                openButton.setAttribute('aria-expanded', 'true');
            });
            closeButton.addEventListener('click', closeSidebar);
            backdrop.addEventListener('click', closeSidebar);
            sidebar.querySelectorAll('nav a').forEach((link) => link.addEventListener('click', closeSidebar));

            document.addEventListener('click', (event) => {
                if (!profileMenu.contains(event.target)) {
                    profileMenu.open = false;
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && profileMenu.open) {
                    profileMenu.open = false;
                    profileMenu.querySelector('summary').focus();
                }
            });
        })();
    </script>
</body>
</html>
