<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dokumen Cetak') | CBT SMKS YAPIIM</title>
    @include('layouts.print-styles')
    <style>
        body { margin: 0; background: #eef2f7; }
        .screen-wrap, .screen-wrap * { box-sizing: border-box; }
        @media print { body { background: white; } }
    </style>
    @yield('styles')
    @include('layouts.session-history')
</head>
<body>
    <main class="screen-wrap">
        @yield('content')
    </main>
    <script>
        function printDocument() {
            window.print();
        }
    </script>
</body>
</html>
