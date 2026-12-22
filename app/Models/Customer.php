<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'normalized_phone',
        'address',
    ];

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeSearch(Builder $query, ?string $q): Builder
    {
        $term = trim((string) $q);

        if ($term === '') {
            return $query;
        }

        $like = "%{$term}%";

        return $query->where(function (Builder $sub) use ($like): void {
            $sub->where('name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('normalized_phone', 'like', $like);
        });
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
