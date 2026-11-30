@extends('layouts.portal')

@push('head')
    @include('layouts.print-styles')
    <style>
        .screen-wrap { margin: 0 auto; padding: 0; }
        @media screen {
            .print-preview { overflow-x: auto; }
            .print-preview .paper { min-width: 560px; }
        }
        @media print {
            body { min-height: 0 !important; background: white !important; }
            #portal-sidebar, #portal-backdrop, #portal-header { display: none !important; }
            #portal-shell, #portal-body, #portal-content { display: block; min-height: 0; max-width: none; margin: 0; padding: 0; }
        }
    </style>
@endpush

@section('content')
    <div class="screen-wrap print-preview">
        @yield('print-content')
    </div>
    <script>
        function printDocument() {
            window.print();
        }
    </script>
@endsection
