<?php

namespace App\Http\Controllers;

use App\Http\Requests\Devices\StoreDeviceRequest;
use App\Http\Requests\Devices\UpdateDeviceRequest;
use App\Models\Device;
use App\Services\CustomerService;
use App\Services\DeviceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function __construct(
        private readonly DeviceService $devices,
        private readonly CustomerService $customers,
    ) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $customerIdParam = $request->query('customerId');
        $customerId = is_string($customerIdParam) && ctype_digit($customerIdParam) && (int) $customerIdParam > 0
            ? (int) $customerIdParam
            : null;

        $selectedParam = $request->query('selected');
        $selectedDevice = is_string($selectedParam) && ctype_digit($selectedParam)
            ? $this->devices->findDetail((int) $selectedParam)
            : null;

        return view('devices.index', [
            'devices' => $this->devices->paginate($q, $customerId),
            'customerOptions' => $this->customers->allOrderedByName(),
            'selectedDevice' => $selectedDevice,
            'q' => $q,
            'customerId' => $customerId,
        ]);
    }

    public function store(StoreDeviceRequest $request): RedirectResponse
    {
        $device = $this->devices->create($request->validated());

        return redirect()
            ->route('devices.index', ['selected' => $device->id])
            ->with('status', 'Perangkat berhasil ditambahkan.');
    }

    public function update(UpdateDeviceRequest $request, Device $device): RedirectResponse
    {
        $updated = $this->devices->update($device, $request->validated());

        return redirect()
            ->route('devices.index', ['selected' => $updated->id])
            ->with('status', 'Perubahan perangkat berhasil disimpan.');
    }
}
