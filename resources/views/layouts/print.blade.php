@php
    $businessProfile = $business ?? config('business', []);
    $businessName = $businessProfile['name'] ?? config('business.name', 'E-Service TPWF');
    $pageSize = trim($__env->yieldContent('page_size', 'A4 portrait'));
    $pageMargin = trim($__env->yieldContent('page_margin', '12mm'));
    $extraBodyClass = trim($__env->yieldContent('body_class', ''));
    $bodyClass = trim('print-page-body '.$extraBodyClass);
    $sheetClass = trim($__env->yieldContent('sheet_class', 'report-print-sheet'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@hasSection('title')@yield('title') — {{ $businessName }}@else{{ $businessName }}@endif</title>
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page {
            size: {{ $pageSize }};
            margin: {{ $pageMargin }};
        }
    </style>
</head>
<body class="{{ $bodyClass }}">
    @hasSection('toolbar')
        <div class="report-print-toolbar print-hidden">
            @yield('toolbar')
        </div>
    @endif

    <main class="{{ $sheetClass }}">
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
