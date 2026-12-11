<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Camera extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'device_id',
        'name',
        'channel',
        'description',
        'location',

        // Características
        'has_audio',
        'supports_ptz',

        // Capacidades de detección
        'supports_motion_detection',
        'supports_person_detection',
        'supports_vehicle_detection',

        // Capacidades de disuasión
        'supports_siren',
        'supports_light',

        // Visualización
        'snapshot_path',
        'sort_order',

        // Estado
        'status',
        'is_active',
        'last_seen_at',
        'last_checked_at',
        'last_error',

        // Configuración adicional
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'channel' => 'integer',
            'sort_order' => 'integer',

            'has_audio' => 'boolean',
            'supports_ptz' => 'boolean',

            'supports_motion_detection' => 'boolean',
            'supports_person_detection' => 'boolean',
            'supports_vehicle_detection' => 'boolean',

            'supports_siren' => 'boolean',
            'supports_light' => 'boolean',

            'is_active' => 'boolean',

            'last_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',

            'settings' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function protectionSetting(): HasOne
    {
        return $this->hasOne(CameraProtectionSetting::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function streams(): HasMany
    {
        return $this->hasMany(CameraStream::class);
    }

    public function mainStream(): HasOne
    {
        return $this->hasOne(CameraStream::class)
            ->where('type', CameraStream::TYPE_MAIN);
    }

    public function subStream(): HasOne
    {
        return $this->hasOne(CameraStream::class)
            ->where('type', CameraStream::TYPE_SUB);
    }

    public function liveStream(): HasOne
    {
        return $this->hasOne(CameraStream::class)
            ->where('is_default_live', true)
            ->where('is_active', true);
    }

    public function recordingStream(): HasOne
    {
        return $this->hasOne(CameraStream::class)
            ->where('is_default_recording', true)
            ->where('is_active', true);
    }

    public function recordingPolicy(): HasOne
    {
        return $this->hasOne(RecordingPolicy::class);
    }

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    public function recordingJobs(): HasMany
    {
        return $this->hasMany(RecordingJob::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeviceEvent::class);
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

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ONLINE);
    }

    public function scopeOffline(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OFFLINE);
    }

    public function scopeForDevice(
        Builder $query,
        int $deviceId
    ): Builder {
        return $query->where('device_id', $deviceId);
    }

    public function scopeForSite(
        Builder $query,
        int $siteId
    ): Builder {
        return $query->whereHas(
            'device',
            fn(Builder $query) => $query->where('site_id', $siteId)
        );
    }

    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        return $query->whereHas(
            'device.site',
            function (Builder $query) use ($user) {
                $query->accessibleBy($user);

                if (! $user->isSuperAdmin()) {
                    $query->active();
                }
            }
        );
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')
            ->orderBy('channel');
    }

    public function scopeSearch(
        Builder $query,
        string $search
    ): Builder {
        return $query->where(function (Builder $query) use ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%")
                ->orWhereHas('device', function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%");
                });
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isOnline(): bool
    {
        return $this->status === self::STATUS_ONLINE;
    }

    public function isRecording(): bool
    {
        return $this->recordingJobs()
            ->where('status', 'running')
            ->exists();
    }

    public function canBeAccessedBy(User $user): bool
    {
        if ($this->trashed()) {
            return false;
        }

        return $this->device?->site?->canBeAccessedBy($user)
            ?? false;
    }

    public function markOnline(): void
    {
        $this->update([
            'status' => self::STATUS_ONLINE,
            'last_seen_at' => now(),
            'last_checked_at' => now(),
            'last_error' => null,
        ]);
    }

    public function markOffline(?string $error = null): void
    {
        $this->update([
            'status' => self::STATUS_OFFLINE,
            'last_checked_at' => now(),
            'last_error' => $error,
        ]);
    }

    public function markError(?string $error = null): void
    {
        $this->update([
            'status' => self::STATUS_ERROR,
            'last_checked_at' => now(),
            'last_error' => $error,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ONLINE => 'En línea',
            self::STATUS_OFFLINE => 'Desconectada',
            self::STATUS_ERROR => 'Error',
            default => 'Sin comprobar',
        };
    }

    public function getChannelLabelAttribute(): string
    {
        return 'Canal ' . $this->channel;
    }

    public function getFullNameAttribute(): string
    {
        return $this->device
            ? $this->device->name . ' - ' . $this->name
            : $this->name;
    }
}
