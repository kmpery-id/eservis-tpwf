<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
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

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
