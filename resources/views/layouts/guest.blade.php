@php
    $businessName = $business['name'] ?? config('business.name', 'E-Service TPWF');
    $wrapperClass = $wrapperClass ?? 'login-page';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') — {{ $businessName }}@elseif(isset($title) && $title){{ $title }} — {{ $businessName }}@else{{ $businessName }}@endif</title>
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="{{ $wrapperClass }}">
        @isset($slot)
            {{ $slot }}
        @else
            @yield('content')
        @endisset
    </div>

    <x-confirm-dialog />
</body>
</html>
