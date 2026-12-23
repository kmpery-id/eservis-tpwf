@php
    $businessProfile = $business ?? config('business', []);
    $businessName = $businessProfile['name'] ?? config('business.name', 'E-Service TPWF');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@hasSection('title')@yield('title') — {{ $businessName }}@else{{ $businessName }}@endif</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
    </style>
</head>
<body class="print-page-body">
    @hasSection('toolbar')
        <div class="report-print-toolbar">
            @yield('toolbar')
        </div>
    @endif

    <main class="report-print-sheet">
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
