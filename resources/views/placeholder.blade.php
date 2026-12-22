@extends('layouts.app')

@section('title', $title)

@section('content')
    <section class="page-stack">
        <x-breadcrumbs :items="$breadcrumbs" />

        <div class="page-heading">
            <div>
                <p class="eyebrow">{{ $eyebrow }}</p>
                <h2>{{ $title }}</h2>
            </div>
        </div>

        <div class="panel">
            <p class="muted">Halaman ini dikerjakan pada task berikutnya ({{ $taskCode }}).</p>
        </div>
    </section>
@endsection
