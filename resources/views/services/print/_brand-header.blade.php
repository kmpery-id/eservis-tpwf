@php
    use App\Services\InvoiceService;

    $businessName = (string) ($business['name'] ?? config('business.name', 'E-Service TPWF'));
    $businessAddress = trim((string) ($business['address'] ?? ''));
    $contactLine = InvoiceService::contactLine($business);
@endphp

<header class="receipt-header">
    <div class="receipt-brand-lockup">
        <img alt="Logo {{ $businessName }}" class="receipt-brand-mark" src="{{ asset('images/brand-mark.svg') }}">
        <div>
            <h2>{{ $businessName }}</h2>
            @if ($businessAddress !== '')
                <p>{{ $businessAddress }}</p>
            @endif
            @if ($contactLine !== '')
                <p>{{ $contactLine }}</p>
            @endif
        </div>
    </div>
    <div class="receipt-code compact-code">
        <span>No. Servis</span>
        <strong>{{ $serviceCode }}</strong>
    </div>
</header>
