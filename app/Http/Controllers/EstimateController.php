<?php

namespace App\Http\Controllers;

use App\Enums\ItemType;
use App\Http\Requests\Services\StoreServiceItemRequest;
use App\Http\Requests\Services\UpdateServiceItemRequest;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\EstimateService;
use App\Support\BackUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EstimateController extends Controller
{
    public function storeItem(
        StoreServiceItemRequest $request,
        Service $service,
        EstimateService $estimateService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $item = $estimateService->addItem($service, $actor, $request->validated());

        $message = $item->item_type === ItemType::COMPONENT
            ? 'Kebutuhan komponen berhasil ditambahkan.'
            : 'Biaya jasa berhasil ditambahkan.';

        return $this->redirectToService($request, $service->id, $message);
    }

    public function updateItem(
        UpdateServiceItemRequest $request,
        int $item,
        EstimateService $estimateService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $serviceItem = $request->serviceItem();
        $updated = $estimateService->updateServiceFee($serviceItem, $actor, $request->validated());

        return $this->redirectToService($request, $updated->service_id, 'Biaya jasa berhasil diperbarui.');
    }

    public function destroyItem(
        Request $request,
        int $item,
        EstimateService $estimateService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $serviceItem = ServiceItem::query()->with('service')->find($item);
        $serviceId = $serviceItem?->service_id;

        $estimateService->deleteItem($serviceItem, $actor);

        return $this->redirectToService($request, (int) $serviceId, 'Item estimasi berhasil dihapus.');
    }

    public function reviewDiagnosis(
        Request $request,
        int $diagnosis,
        EstimateService $estimateService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $record = Diagnosis::query()->with('service')->find($diagnosis);
        $reviewed = $estimateService->prepare($record, $actor);

        return $this->redirectToService($request, $reviewed->service_id, 'Estimasi berhasil disiapkan untuk persetujuan pelanggan.');
    }

    private function redirectToService(Request $request, int $serviceId, string $message): RedirectResponse
    {
        $rawBack = $request->input('back');
        $back = is_scalar($rawBack) ? BackUrl::sanitize((string) $rawBack) : null;

        $routeParams = ['service' => $serviceId];
        if ($back !== null && $back !== BackUrl::DEFAULT_SERVICES_PATH) {
            $routeParams['back'] = $back;
        }

        return redirect()
            ->route('services.show', $routeParams)
            ->with('status', $message);
    }
}
