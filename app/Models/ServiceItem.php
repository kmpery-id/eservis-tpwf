<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\Role;
use Database\Factories\ServiceItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceItem extends Model
{
    /** @use HasFactory<ServiceItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_id',
        'diagnosis_id',
        'item_type',
        'item_name',
        'description',
        'qty',
        'unit_price',
        'subtotal',
        'created_by_role',
        'approval_status',
        'is_locked',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => ItemType::class,
            'qty' => 'integer',
            'unit_price' => 'integer',
            'subtotal' => 'integer',
            'created_by_role' => Role::class,
            'approval_status' => ApprovalStatus::class,
            'is_locked' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(Diagnosis::class);
    }

    public function approvalItems(): HasMany
    {
        return $this->hasMany(CustomerApprovalItem::class, 'service_item_id');
    }
}
