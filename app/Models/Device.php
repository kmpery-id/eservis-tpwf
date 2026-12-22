<?php

namespace App\Models;

use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'device_type',
        'brand',
        'model',
        'serial_number',
        'notes',
    ];

    /**
     * @param  Builder<Device>  $query
     * @return Builder<Device>
     */
    public function scopeWithCustomerName(Builder $query): Builder
    {
        return $query
            ->join('customers', 'customers.id', '=', 'devices.customer_id')
            ->select(['devices.*', 'customers.name as customer_name']);
    }

    /**
     * @param  Builder<Device>  $query
     * @return Builder<Device>
     */
    public function scopeSearch(Builder $query, ?string $q): Builder
    {
        $term = trim((string) $q);

        if ($term === '') {
            return $query;
        }

        $like = "%{$term}%";

        return $query->where(function (Builder $sub) use ($like): void {
            $sub->where('devices.device_type', 'like', $like)
                ->orWhere('devices.brand', 'like', $like)
                ->orWhere('devices.model', 'like', $like)
                ->orWhere('devices.serial_number', 'like', $like)
                ->orWhere('customers.name', 'like', $like);
        });
    }

    /**
     * @param  Builder<Device>  $query
     * @return Builder<Device>
     */
    public function scopeForCustomer(Builder $query, ?int $customerId): Builder
    {
        if ($customerId === null || $customerId <= 0) {
            return $query;
        }

        return $query->where('devices.customer_id', $customerId);
    }

    /**
     * @param  Builder<Device>  $query
     * @return Builder<Device>
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('devices.created_at')->orderByDesc('devices.id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
