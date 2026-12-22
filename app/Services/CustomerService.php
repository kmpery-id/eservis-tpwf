<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\Phone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public const int PER_PAGE = 20;

    public const int HISTORY_LIMIT = 10;

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    public function paginate(?string $q = null, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return Customer::query()
            ->search($q)
            ->latestFirst()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Customer>
     */
    public function allOrderedByName(): Collection
    {
        return Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    public function findDetail(int $customerId): ?Customer
    {
        $customer = Customer::query()->find($customerId);
        if ($customer === null) {
            return null;
        }

        $devices = $customer->devices()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $services = $customer->services()
            ->with('device')
            ->latestReceived()
            ->limit(self::HISTORY_LIMIT)
            ->get();

        $customer->setRelation('devices', $devices);
        $customer->setRelation('services', $services);

        return $customer;
    }

    /**
     * @param  array{name: string, phone: string, address?: ?string}  $data
     */
    public function create(array $data): Customer
    {
        $name = trim((string) $data['name']);
        $phone = trim((string) $data['phone']);
        $normalizedPhone = Phone::normalize($phone);
        $address = isset($data['address']) && is_string($data['address']) ? trim($data['address']) : '';

        return DB::transaction(function () use ($name, $phone, $normalizedPhone, $address): Customer {
            $duplicate = Customer::query()
                ->where('normalized_phone', $normalizedPhone)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'phone' => 'Nomor HP sudah terdaftar pada pelanggan lain. Cek data existing sebelum membuat pelanggan baru.',
                ]);
            }

            return Customer::query()->create([
                'name' => $name,
                'phone' => $phone,
                'normalized_phone' => $normalizedPhone,
                'address' => $address !== '' ? $address : null,
            ]);
        });
    }

    /**
     * @param  array{name: string, phone: string, address?: ?string}  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        $name = trim((string) $data['name']);
        $phone = trim((string) $data['phone']);
        $normalizedPhone = Phone::normalize($phone);
        $address = isset($data['address']) && is_string($data['address']) ? trim($data['address']) : '';

        return DB::transaction(function () use ($customer, $name, $phone, $normalizedPhone, $address): Customer {
            /** @var Customer $locked */
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            $duplicate = Customer::query()
                ->where('normalized_phone', $normalizedPhone)
                ->whereKeyNot($locked->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'phone' => 'Nomor HP sudah digunakan pelanggan lain.',
                ]);
            }

            $locked->forceFill([
                'name' => $name,
                'phone' => $phone,
                'normalized_phone' => $normalizedPhone,
                'address' => $address !== '' ? $address : null,
            ])->save();

            return $locked->refresh();
        });
    }
}
