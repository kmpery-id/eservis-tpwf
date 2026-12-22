@extends('layouts.app')

@section('title', 'Buat Tiket Servis')

@section('content')
    <section class="page-stack intake-page">
        <div class="page-heading">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Dashboard', 'href' => route('dashboard')],
                    ['label' => 'Tiket Servis', 'href' => route('services.index')],
                    ['label' => 'Buat Baru'],
                ]" />
                <h2>Buat Tiket Servis</h2>
            </div>
        </div>

        @include('services._intake-form', [
            'presentation' => 'page',
            'technicians' => $technicians,
            'deviceTypes' => $deviceTypes,
            'serviceTypes' => $serviceTypes,
            'claimServiceType' => $claimServiceType,
        ])
    </section>
@endsection
