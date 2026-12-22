<?php

namespace App\Models;

use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use Database\Factories\CustomerApprovalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerApproval extends Model
{
    /** @use HasFactory<CustomerApprovalFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_id',
        'approval_code',
        'status',
        'note',
        'proposal_snapshot_json',
        'total_service_cost_snapshot',
        'confirmed_by',
        'confirmation_source',
        'confirmed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'proposal_snapshot_json' => 'array',
            'total_service_cost_snapshot' => 'integer',
            'confirmation_source' => ApprovalSource::class,
            'confirmed_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerApprovalItem::class, 'approval_id');
    }
}
