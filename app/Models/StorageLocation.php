<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageLocation extends Model
{
    use HasFactory;

    public const DRIVER_LOCAL = 'local';
    public const DRIVER_S3 = 's3';

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'name',
        'driver',
        'disk',
        'root_path',
        'bucket',
        'region',
        'endpoint',
        'access_key',
        'secret_key',
        'capacity_bytes',
        'used_bytes',
        'available_bytes',
        'is_default',
        'is_active',
        'status',
        'last_checked_at',
        'last_error',
        'settings',
    ];

    protected $hidden = [
        'access_key',
        'secret_key',
    ];

    protected function casts(): array
    {
        return [
            'access_key' => 'encrypted',
            'secret_key' => 'encrypted',

            'capacity_bytes' => 'integer',
            'used_bytes' => 'integer',
            'available_bytes' => 'integer',

            'is_default' => 'boolean',
            'is_active' => 'boolean',

            'last_checked_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    public function recordingPolicies(): HasMany
    {
        return $this->hasMany(RecordingPolicy::class);
    }

    public function recordingJobs(): HasMany
    {
        return $this->hasMany(RecordingJob::class);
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

    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ONLINE);
    }

    public function scopeLocal(Builder $query): Builder
    {
        return $query->where('driver', self::DRIVER_LOCAL);
    }

    public function scopeRemote(Builder $query): Builder
    {
        return $query->where('driver', '!=', self::DRIVER_LOCAL);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isLocal(): bool
    {
        return $this->driver === self::DRIVER_LOCAL;
    }

    public function isRemote(): bool
    {
        return ! $this->isLocal();
    }

    public function isOnline(): bool
    {
        return $this->status === self::STATUS_ONLINE;
    }

    public function hasAvailableSpace(int $bytes): bool
    {
        if ($this->available_bytes === null) {
            return false;
        }

        return $this->available_bytes >= $bytes;
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getUsagePercentageAttribute(): ?float
    {
        if (! $this->capacity_bytes) {
            return null;
        }

        return round(
            ($this->used_bytes / $this->capacity_bytes) * 100,
            2
        );
    }

    public function getUsedGbAttribute(): float
    {
        return round($this->used_bytes / 1000000000, 2);
    }

    public function getAvailableGbAttribute(): ?float
    {
        if ($this->available_bytes === null) {
            return null;
        }

        return round(
            $this->available_bytes / 1000000000,
            2
        );
    }

    public function getCapacityGbAttribute(): ?float
    {
        if ($this->capacity_bytes === null) {
            return null;
        }

        return round(
            $this->capacity_bytes / 1000000000,
            2
        );
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ONLINE => 'Disponible',
            self::STATUS_OFFLINE => 'Desconectado',
            self::STATUS_ERROR => 'Error',
            default => 'Sin comprobar',
        };
    }
}
