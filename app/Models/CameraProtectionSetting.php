<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CameraProtectionSetting extends Model
{
    use HasFactory;

    public const MODE_ALWAYS = 'always';
    public const MODE_SCHEDULED = 'scheduled';

    protected $fillable = [
        'camera_id',
        'is_enabled',
        'mode',
        'paused_until',
        'cooldown_seconds',
        'include_snapshot',
        'include_clip',
        'auto_siren',
        'siren_duration_seconds',
        'updated_by',
    ];

    protected $attributes = [
        'is_enabled' => false,
        'mode' => self::MODE_ALWAYS,
        'cooldown_seconds' => 60,
        'include_snapshot' => true,
        'include_clip' => true,
        'auto_siren' => false,
        'siren_duration_seconds' => 30,
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'paused_until' => 'datetime',
            'cooldown_seconds' => 'integer',
            'include_snapshot' => 'boolean',
            'include_clip' => 'boolean',
            'auto_siren' => 'boolean',
            'siren_duration_seconds' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(CameraProtectionSchedule::class);
    }

    public function eventTypes(): HasMany
    {
        return $this->hasMany(CameraProtectionEventType::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CameraProtectionRecipient::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function scopeDisabled(Builder $query): Builder
    {
        return $query->where('is_enabled', false);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isPaused(): bool
    {
        return $this->paused_until !== null
            && $this->paused_until->isFuture();
    }

    public function isAlways(): bool
    {
        return $this->mode === self::MODE_ALWAYS;
    }

    public function isScheduled(): bool
    {
        return $this->mode === self::MODE_SCHEDULED;
    }

    public function canOperate(): bool
    {
        $camera = $this->camera;
        $device = $camera?->device;
        $site = $device?->site;

        return $camera !== null
            && ! $camera->trashed()
            && $camera->is_active
            && $device !== null
            && ! $device->trashed()
            && $device->is_active
            && $site !== null
            && ! $site->trashed()
            && $site->is_active;
    }

    public function isAvailable(): bool
    {
        return $this->is_enabled
            && ! $this->isPaused()
            && $this->canOperate();
    }

    public function enable(?int $userId = null): void
    {
        $this->update([
            'is_enabled' => true,
            'paused_until' => null,
            'updated_by' => $userId,
        ]);
    }

    public function disable(?int $userId = null): void
    {
        $this->update([
            'is_enabled' => false,
            'paused_until' => null,
            'updated_by' => $userId,
        ]);
    }

    public function pause(
        int $minutes,
        ?int $userId = null
    ): void {
        if ($minutes <= 0) {
            throw new \InvalidArgumentException(
                'La duración debe ser mayor a cero.'
            );
        }

        $this->update([
            'paused_until' => now()->addMinutes($minutes),
            'updated_by' => $userId,
        ]);
    }

    public function resume(?int $userId = null): void
    {
        $this->update([
            'paused_until' => null,
            'updated_by' => $userId,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getModeLabelAttribute(): string
    {
        return match ($this->mode) {
            self::MODE_ALWAYS => 'Todo el día',
            self::MODE_SCHEDULED => 'Por horarios',
            default => 'Desconocido',
        };
    }
}
