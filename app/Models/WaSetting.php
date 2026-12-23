<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaSetting extends Model
{
    public const CREATED_AT = null;

    protected $table = 'wa_settings';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'auto_send',
        'test_mode',
        'test_number',
        'linked_phone',
        'updated_by',
        'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'auto_send' => 'boolean',
            'test_mode' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        /** @var self $row */
        $row = self::query()->firstOrCreate(
            ['id' => 1],
            [
                'auto_send' => false,
                'test_mode' => true,
                'test_number' => null,
                'linked_phone' => null,
                'updated_by' => null,
                'updated_at' => now(),
            ],
        );

        return $row;
    }
}
