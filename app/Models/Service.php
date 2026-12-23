<?php

namespace App\Models;

use App\Enums\ServiceStatus;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    public const TYPE_GENERAL = 'Service Umum';

    public const TYPE_WARRANTY_CLAIM = 'Claim Garansi';

    /**
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopeLatestReceived(Builder $query): Builder
    {
        return $query->orderByDesc('received_at')->orderByDesc('id');
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_code',
        'public_token',
        'customer_id',
        'device_id',
        'service_type',
        'technician_id',
        'complaint',
        'condition_received',
        'accessories',
        'status',
        'estimated_cost',
        'estimated_completion',
        'wa_notify',
        'received_at',
        'completed_at',
        'picked_up_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ServiceStatus::class,
            'estimated_cost' => 'integer',
            'wa_notify' => 'boolean',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
            'picked_up_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(CustomerApproval::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ServiceStatusHistory::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ServiceActivity::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(ServiceReview::class);
    }

    public function waOutboxMessages(): HasMany
    {
        return $this->hasMany(WaOutboxMessage::class, 'service_id');
    }
}
