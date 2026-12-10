<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Site extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'owner_id',
        'created_by',
        'name',
        'description',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'latitude',
        'longitude',
        'timezone',
        'is_active',
        'protection_enabled',
        'protection_paused_until',
        'protection_updated_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',

            'protection_enabled' => 'boolean',
            'protection_paused_until' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */


    public function protectionUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'protection_updated_by'
        );
    }


    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_user')
            ->withPivot([
                'assigned_by',
                'is_active',
            ])
            ->withTimestamps();
    }

    public function gateways(): HasMany
    {
        return $this->hasMany(Gateway::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function cameras(): HasManyThrough
    {
        return $this->hasManyThrough(
            Camera::class,
            Device::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForOwner(
        Builder $query,
        int $ownerId
    ): Builder {
        return $query->where('owner_id', $ownerId);
    }

    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where('owner_id', $user->id)
                ->orWhereHas('users', function (Builder $query) use ($user) {
                    $query->where('users.id', $user->id)
                        ->where('site_user.is_active', true);
                });
        });
    }

    public function scopeSearch(
        Builder $query,
        string $search
    ): Builder {
        return $query->where(function (Builder $query) use ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('address', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhereHas('owner', function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->owner_id === (int) $user->id;
    }

    public function canBeAccessedBy(User $user): bool
    {
        if ($this->trashed()) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $this->is_active) {
            return false;
        }

        if ($this->isOwnedBy($user)) {
            return true;
        }

        return $this->users()
            ->where('users.id', $user->id)
            ->wherePivot('is_active', true)
            ->exists();
    }
}
