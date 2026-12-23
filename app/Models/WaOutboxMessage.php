<?php

namespace App\Models;

use App\Enums\WaEventType;
use App\Enums\WaOutboxStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaOutboxMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'wa_outbox';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_id',
        'event_type',
        'dedupe_key',
        'recipient_phone',
        'recipient_name',
        'payload_json',
        'status',
        'attempts',
        'next_attempt_at',
        'last_error',
        'sent_to',
        'rendered_text',
        'wa_message_id',
        'created_by',
        'created_at',
        'sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_id' => 'integer',
            'event_type' => WaEventType::class,
            'status' => WaOutboxStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $decoded = json_decode($this->payload_json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
