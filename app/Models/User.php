<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'is_active',
        'session_version',
        'last_login_at',
        'session_expires_at',
        'session_last_seen_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'session_version' => 'integer',
            'last_login_at' => 'datetime',
            'session_expires_at' => 'datetime',
            'session_last_seen_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActiveTechnicians(Builder $query): Builder
    {
        return $query
            ->where('role', Role::TEKNISI)
            ->where('is_active', true)
            ->orderBy('name');
    }

    public function isOffice(): bool
    {
        return in_array($this->role, [Role::KEPALA_TOKO, Role::ADMIN_SERVICE], true);
    }

    public function isKepalaToko(): bool
    {
        return $this->role === Role::KEPALA_TOKO;
    }

    public function isTechnician(): bool
    {
        return $this->role === Role::TEKNISI;
    }

    public function createdServices(): HasMany
    {
        return $this->hasMany(Service::class, 'created_by');
    }

    public function assignedServices(): HasMany
    {
        return $this->hasMany(Service::class, 'technician_id');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'technician_id');
    }

    public function confirmedApprovals(): HasMany
    {
        return $this->hasMany(CustomerApproval::class, 'confirmed_by');
    }

    public function receivedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'received_by');
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(ServiceStatusHistory::class, 'changed_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ServiceActivity::class, 'created_by');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ServiceReview::class, 'technician_id');
    }
}
