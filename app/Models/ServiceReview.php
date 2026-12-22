<?php

namespace App\Models;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;
use Database\Factories\ServiceReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceReview extends Model
{
    /** @use HasFactory<ServiceReviewFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_id',
        'rating',
        'resolution',
        'admin_service',
        'comment',
        'technician_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'resolution' => ReviewResolution::class,
            'admin_service' => AdminServiceRating::class,
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }
}
