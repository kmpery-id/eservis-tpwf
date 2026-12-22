<?php

namespace App\Models;

use Database\Factories\ServiceActivityPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceActivityPhoto extends Model
{
    /** @use HasFactory<ServiceActivityPhotoFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'activity_id',
        'stored_name',
        'original_name',
        'mime_type',
        'size_bytes',
        'public_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ServiceActivity::class, 'activity_id');
    }
}
