<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecordingPolicy extends Model
{
    use HasFactory;

    public const MODE_DISABLED = 'disabled';
    public const MODE_CONTINUOUS = 'continuous';
    public const MODE_EVENT = 'event';
    public const MODE_SCHEDULED = 'scheduled';
    public const MODE_MANUAL = 'manual';

    public const ENGINE_MEDIAMTX = 'mediamtx';
    public const ENGINE_FFMPEG = 'ffmpeg';

    public const CONTAINER_FMP4 = 'fmp4';
    public const CONTAINER_MP4 = 'mp4';
    public const CONTAINER_MPEGTS = 'mpegts';

    protected $fillable = [
        'camera_id',
        'camera_stream_id',
        'storage_location_id',
        'mode',
        'engine',
        'retention_days',
        'segment_duration_seconds',
        'container',
        'pre_event_seconds',
        'post_event_seconds',
        'event_types',
        'schedule',
        'record_audio',
        'is_active',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'retention_days' => 'integer',
            'segment_duration_seconds' => 'integer',
            'pre_event_seconds' => 'integer',
            'post_event_seconds' => 'integer',

            'event_types' => 'array',
            'schedule' => 'array',
            'settings' => 'array',

            'record_audio' => 'boolean',
            'is_active' => 'boolean',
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

    public function cameraStream(): BelongsTo
    {
        return $this->belongsTo(CameraStream::class);
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class);
    }

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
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

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('mode', '!=', self::MODE_DISABLED);
    }

    public function scopeContinuous(Builder $query): Builder
    {
        return $query->where('mode', self::MODE_CONTINUOUS);
    }

    public function scopeEventBased(Builder $query): Builder
    {
        return $query->where('mode', self::MODE_EVENT);
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('mode', self::MODE_SCHEDULED);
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

    public function isEnabled(): bool
    {
        return $this->is_active
            && $this->mode !== self::MODE_DISABLED;
    }

    public function isContinuous(): bool
    {
        return $this->mode === self::MODE_CONTINUOUS;
    }

    public function isEventBased(): bool
    {
        return $this->mode === self::MODE_EVENT;
    }

    public function isScheduled(): bool
    {
        return $this->mode === self::MODE_SCHEDULED;
    }

    public function isManual(): bool
    {
        return $this->mode === self::MODE_MANUAL;
    }

    public function usesMediaMtx(): bool
    {
        return $this->engine === self::ENGINE_MEDIAMTX;
    }

    public function usesFfmpeg(): bool
    {
        return $this->engine === self::ENGINE_FFMPEG;
    }

    public function acceptsEvent(string $type): bool
    {
        if (! $this->isEnabled() || ! $this->isEventBased()) {
            return false;
        }

        return in_array(
            $type,
            $this->event_types ?? [],
            true
        );
    }

    public function enable(): void
    {
        $this->update([
            'is_active' => true,
        ]);
    }

    public function disable(): void
    {
        $this->update([
            'is_active' => false,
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
            self::MODE_DISABLED => 'Deshabilitada',
            self::MODE_CONTINUOUS => 'Continua',
            self::MODE_EVENT => 'Por eventos',
            self::MODE_SCHEDULED => 'Programada',
            self::MODE_MANUAL => 'Manual',
            default => 'Desconocida',
        };
    }

    public function getEngineLabelAttribute(): string
    {
        return match ($this->engine) {
            self::ENGINE_MEDIAMTX => 'MediaMTX',
            self::ENGINE_FFMPEG => 'FFmpeg',
            default => ucfirst($this->engine),
        };
    }

    public function getSegmentDurationMinutesAttribute(): float
    {
        return round(
            $this->segment_duration_seconds / 60,
            2
        );
    }

    public function getEstimatedRetentionBytesAttribute(): ?int
    {
        if (! $this->isEnabled() || ! $this->isContinuous()) {
            return null;
        }

        $stream = $this->cameraStream
            ?? $this->camera?->recordingStream;

        if (! $stream || $stream->estimated_daily_bytes === null) {
            return null;
        }

        return $stream->estimated_daily_bytes
            * $this->retention_days;
    }
}
