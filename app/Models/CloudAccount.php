<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CloudAccount extends Model
{
    public const PROVIDER_HIKCONNECT = 'hikconnect';
    public const PROVIDER_DAHUA = 'dahua';
    public const PROVIDER_EZVIZ = 'ezviz';

    protected $fillable = [
        'name',
        'provider',
        'username',
        'password',
        'is_active',
        'last_connected_at',
        'last_error',
    ];

    protected $hidden = [
        'username',
        'password',
    ];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'password' => 'encrypted',
            'is_active' => 'boolean',
            'last_connected_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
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

    public function scopeHikConnect(Builder $query): Builder
    {
        return $query->where(
            'provider',
            self::PROVIDER_HIKCONNECT
        );
    }

    public function scopeDahua(Builder $query): Builder
    {
        return $query->where(
            'provider',
            self::PROVIDER_DAHUA
        );
    }

    public function scopeEzviz(Builder $query): Builder
    {
        return $query->where(
            'provider',
            self::PROVIDER_EZVIZ
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isHikConnect(): bool
    {
        return $this->provider === self::PROVIDER_HIKCONNECT;
    }

    public function isDahua(): bool
    {
        return $this->provider === self::PROVIDER_DAHUA;
    }

    public function isEzviz(): bool
    {
        return $this->provider === self::PROVIDER_EZVIZ;
    }

    public function hasCredentials(): bool
    {
        return filled($this->username)
            && filled($this->password);
    }

    public function markConnected(): void
    {
        $this->update([
            'last_connected_at' => now(),
            'last_error' => null,
        ]);
    }

    public function markError(string $error): void
    {
        $this->update([
            'last_error' => $error,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getProviderLabelAttribute(): string
    {
        return match ($this->provider) {
            self::PROVIDER_HIKCONNECT => 'Hik-Connect',
            self::PROVIDER_DAHUA => 'Dahua P2P',
            self::PROVIDER_EZVIZ => 'EZVIZ',
            default => ucfirst($this->provider),
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->is_active
            ? 'Activa'
            : 'Inactiva';
    }
}
