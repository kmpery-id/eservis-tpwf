<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ServiceDocumentController extends Controller
{
    public function receipt(
        Request $request,
        Service $service,
        InvoiceService $invoiceService,
    ): View {
        Gate::authorize('view', $service);

        /** @var User $actor */
        $actor = $request->user();
        $data = $invoiceService->receiptData($service);

        return view('services.print.receipt', [
            'business' => $data['business'],
            'service' => $data['service'],
            'payments' => $data['payments'],
            'dpTotal' => $data['dpTotal'],
            'financialSummary' => $data['financialSummary'],
            'trackingUrl' => $data['trackingUrl'],
            'trackingQrSvg' => $data['trackingQrSvg'],
            'staffName' => $actor->name ?: ($data['service']->creator?->name ?? 'Admin Service'),
            'backUrl' => route('services.show', $service),
            'autoPrint' => $request->boolean('autoprint'),
        ]);
    }

    public function invoice(
        Request $request,
        Service $service,
        InvoiceService $invoiceService,
    ): View {
        Gate::authorize('view', $service);

        /** @var User $actor */
        $actor = $request->user();
        $data = $invoiceService->invoiceData($service);

        return view('services.print.invoice', [
            'business' => $data['business'],
            'service' => $data['service'],
            'diagnoses' => $data['diagnoses'],
            'serviceFees' => $data['serviceFees'],
            'components' => $data['components'],
            'payments' => $data['payments'],
            'financialSummary' => $data['financialSummary'],
            'deviceLabel' => InvoiceService::deviceLabel($data['service']),
            'adminName' => $actor->name ?: ($data['service']->creator?->name ?? 'Admin Service'),
            'backUrl' => route('services.show', $service),
            'autoPrint' => $request->boolean('autoprint'),
        ]);
    }
}
