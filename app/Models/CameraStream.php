<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CameraStream extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_MAIN = 'main';
    public const TYPE_SUB = 'sub';
    public const TYPE_THIRD = 'third';
    public const TYPE_CUSTOM = 'custom';

    public const PROTOCOL_RTSP = 'rtsp';
    public const PROTOCOL_RTSPS = 'rtsps';

    public const TRANSPORT_TCP = 'tcp';
    public const TRANSPORT_UDP = 'udp';

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'camera_id',
        'name',
        'type',
        'protocol',
        'stream_path',
        'custom_url',
        'transport',
        'video_codec',
        'audio_codec',
        'width',
        'height',
        'fps',
        'bitrate_kbps',
        'has_audio',
        'is_default_live',
        'is_default_recording',
        'mediamtx_path',
        'status',
        'is_active',
        'last_checked_at',
        'last_seen_at',
        'last_error',
        'settings',
    ];

    protected $hidden = [
        'custom_url',
    ];

    protected function casts(): array
    {
        return [
            'custom_url' => 'encrypted',

            'width' => 'integer',
            'height' => 'integer',
            'fps' => 'decimal:2',
            'bitrate_kbps' => 'integer',

            'has_audio' => 'boolean',
            'is_default_live' => 'boolean',
            'is_default_recording' => 'boolean',
            'is_active' => 'boolean',

            'last_checked_at' => 'datetime',
            'last_seen_at' => 'datetime',

            'settings' => 'array',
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

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ONLINE);
    }

    public function scopeOffline(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OFFLINE);
    }

    public function scopeMain(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_MAIN);
    }

    public function scopeSub(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_SUB);
    }

    public function scopeForLive(Builder $query): Builder
    {
        return $query->where('is_default_live', true)
            ->where('is_active', true);
    }

    public function scopeForRecording(Builder $query): Builder
    {
        return $query->where('is_default_recording', true)
            ->where('is_active', true);
    }

    public function scopeForCamera(
        Builder $query,
        int $cameraId
    ): Builder {
        return $query->where('camera_id', $cameraId);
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

    public function isMain(): bool
    {
        return $this->type === self::TYPE_MAIN;
    }

    public function isSub(): bool
    {
        return $this->type === self::TYPE_SUB;
    }

    public function hasCustomUrl(): bool
    {
        return filled($this->custom_url);
    }

    public function isH264(): bool
    {
        return strtolower((string) $this->video_codec) === 'h264';
    }

    public function isH265(): bool
    {
        return in_array(
            strtolower((string) $this->video_codec),
            ['h265', 'hevc'],
            true
        );
    }

    public function canBeAccessedBy(User $user): bool
    {
        if ($this->trashed()) {
            return false;
        }

        return $this->camera?->canBeAccessedBy($user) ?? false;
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

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_MAIN => 'Principal',
            self::TYPE_SUB => 'Secundario',
            self::TYPE_THIRD => 'Terciario',
            self::TYPE_CUSTOM => 'Personalizado',
            default => ucfirst($this->type),
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ONLINE => 'En línea',
            self::STATUS_OFFLINE => 'Desconectado',
            self::STATUS_ERROR => 'Error',
            default => 'Sin comprobar',
        };
    }

    public function getResolutionAttribute(): ?string
    {
        if (! $this->width || ! $this->height) {
            return null;
        }

        return $this->width . 'x' . $this->height;
    }

    public function getBitrateLabelAttribute(): ?string
    {
        if ($this->bitrate_kbps === null) {
            return null;
        }

        if ($this->bitrate_kbps >= 1000) {
            return number_format(
                $this->bitrate_kbps / 1000,
                2
            ) . ' Mbps';
        }

        return $this->bitrate_kbps . ' kbps';
    }

    public function getEstimatedHourlyBytesAttribute(): ?int
    {
        if (! $this->bitrate_kbps) {
            return null;
        }

        return (int) round(
            ($this->bitrate_kbps * 1000 / 8) * 3600
        );
    }

    public function getEstimatedDailyBytesAttribute(): ?int
    {
        if ($this->estimated_hourly_bytes === null) {
            return null;
        }

        return $this->estimated_hourly_bytes * 24;
    }
}
