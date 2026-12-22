<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use Database\Factories\CustomerApprovalItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerApprovalItem extends Model
{
    /** @use HasFactory<CustomerApprovalItemFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'approval_id',
        'service_item_id',
        'item_type_snapshot',
        'item_name_snapshot',
        'qty_snapshot',
        'description_snapshot',
        'unit_price_snapshot',
        'subtotal_snapshot',
        'decision',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type_snapshot' => ItemType::class,
            'qty_snapshot' => 'integer',
            'unit_price_snapshot' => 'integer',
            'subtotal_snapshot' => 'integer',
            'decision' => ApprovalStatus::class,
        ];
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(CustomerApproval::class, 'approval_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }
}
