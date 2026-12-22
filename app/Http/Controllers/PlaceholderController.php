<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class PlaceholderController extends Controller
{
    public function dashboard(): View
    {
        return view('placeholder', [
            'title' => 'Dashboard',
            'eyebrow' => 'Ringkasan',
            'taskCode' => 'T13',
            'breadcrumbs' => [
                ['label' => 'Dashboard'],
            ],
        ]);
    }

    public function services(): View
    {
        return view('placeholder', [
            'title' => 'Tiket Servis',
            'eyebrow' => 'Operasional',
            'taskCode' => 'T07',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Tiket Servis'],
            ],
        ]);
    }

    public function serviceCreate(): View
    {
        return view('placeholder', [
            'title' => 'Tambah Tiket Servis',
            'eyebrow' => 'Operasional',
            'taskCode' => 'T06',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Tiket Servis', 'href' => route('services.index')],
                ['label' => 'Tambah Tiket'],
            ],
        ]);
    }

    public function customers(): View
    {
        return view('placeholder', [
            'title' => 'Pelanggan',
            'eyebrow' => 'Data Master',
            'taskCode' => 'T05',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Pelanggan'],
            ],
        ]);
    }

    public function devices(): View
    {
        return view('placeholder', [
            'title' => 'Perangkat',
            'eyebrow' => 'Data Master',
            'taskCode' => 'T05',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Perangkat'],
            ],
        ]);
    }

    public function users(): View
    {
        return view('placeholder', [
            'title' => 'Pengguna',
            'eyebrow' => 'Manajemen',
            'taskCode' => 'T04',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Pengguna'],
            ],
        ]);
    }

    public function reports(): View
    {
        return view('placeholder', [
            'title' => 'Laporan',
            'eyebrow' => 'Manajemen',
            'taskCode' => 'T14',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Laporan'],
            ],
        ]);
    }

    public function settings(): View
    {
        return view('placeholder', [
            'title' => 'Pengaturan',
            'eyebrow' => 'Manajemen',
            'taskCode' => 'T16',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'href' => route('dashboard')],
                ['label' => 'Pengaturan'],
            ],
        ]);
    }
}
