<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DeviceService
{
    public const int PER_PAGE = 20;

    public const int HISTORY_LIMIT = 10;

    /**
     * @return LengthAwarePaginator<int, Device>
     */
    public function paginate(?string $q = null, ?int $customerId = null, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return Device::query()
            ->withCustomerName()
            ->forCustomer($customerId)
            ->search($q)
            ->latestFirst()
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findDetail(int $deviceId): ?Device
    {
        $device = Device::query()
            ->with('customer')
            ->find($deviceId);

        if ($device === null) {
            return null;
        }

        $services = $device->services()
            ->with('customer')
            ->latestReceived()
            ->limit(self::HISTORY_LIMIT)
            ->get();

        $device->setRelation('services', $services);

        return $device;
    }

    /**
     * @param  array{customer_id: int|string, device_type: string, brand: string, model: string, serial_number?: ?string, notes?: ?string}  $data
     */
    public function create(array $data): Device
    {
        $serialNumber = isset($data['serial_number']) && is_string($data['serial_number']) ? trim($data['serial_number']) : '';
        $notes = isset($data['notes']) && is_string($data['notes']) ? trim($data['notes']) : '';

        return DB::transaction(function () use ($data, $serialNumber, $notes): Device {
            return Device::query()->create([
                'customer_id' => (int) $data['customer_id'],
                'device_type' => trim((string) $data['device_type']),
                'brand' => trim((string) $data['brand']),
                'model' => trim((string) $data['model']),
                'serial_number' => $serialNumber !== '' ? $serialNumber : null,
                'notes' => $notes !== '' ? $notes : null,
            ]);
        });
    }

    /**
     * @param  array{customer_id: int|string, device_type: string, brand: string, model: string, serial_number?: ?string, notes?: ?string}  $data
     */
    public function update(Device $device, array $data): Device
    {
        $serialNumber = isset($data['serial_number']) && is_string($data['serial_number']) ? trim($data['serial_number']) : '';
        $notes = isset($data['notes']) && is_string($data['notes']) ? trim($data['notes']) : '';

        return DB::transaction(function () use ($device, $data, $serialNumber, $notes): Device {
            /** @var Device $locked */
            $locked = Device::query()->lockForUpdate()->findOrFail($device->id);

            $locked->forceFill([
                'customer_id' => (int) $data['customer_id'],
                'device_type' => trim((string) $data['device_type']),
                'brand' => trim((string) $data['brand']),
                'model' => trim((string) $data['model']),
                'serial_number' => $serialNumber !== '' ? $serialNumber : null,
                'notes' => $notes !== '' ? $notes : null,
            ])->save();

            return $locked->refresh();
        });
    }
}
