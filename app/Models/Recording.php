<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Recording extends Model
{
    use HasFactory;

    public const TYPE_CONTINUOUS = 'continuous';
    public const TYPE_EVENT = 'event';
    public const TYPE_SCHEDULED = 'scheduled';
    public const TYPE_MANUAL = 'manual';

    public const STATUS_RECORDING = 'recording';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_MISSING = 'missing';
    public const STATUS_DELETED = 'deleted';

    protected $fillable = [
        'camera_id',
        'camera_stream_id',
        'storage_location_id',
        'recording_policy_id',
        'recording_job_id',
        'uuid',
        'type',
        'engine',
        'started_at',
        'ended_at',
        'duration_ms',
        'file_path',
        'file_name',
        'container',
        'size_bytes',
        'checksum',
        'video_codec',
        'audio_codec',
        'width',
        'height',
        'fps',
        'has_audio',
        'thumbnail_path',
        'status',
        'expires_at',
        'is_protected',
        'deleted_at',
        'error_message',
        'metadata',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'expires_at' => 'datetime',
            'deleted_at' => 'datetime',

            'duration_ms' => 'integer',
            'size_bytes' => 'integer',

            'width' => 'integer',
            'height' => 'integer',
            'fps' => 'decimal:2',

            'has_audio' => 'boolean',
            'is_protected' => 'boolean',

            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Recording $recording) {
            if (blank($recording->uuid)) {
                $recording->uuid = (string) Str::uuid();
            }
        });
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

    public function recordingPolicy(): BelongsTo
    {
        return $this->belongsTo(RecordingPolicy::class);
    }

    public function recordingJob(): BelongsTo
    {
        return $this->belongsTo(RecordingJob::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForCamera(
        Builder $query,
        int $cameraId
    ): Builder {
        return $query->where('camera_id', $cameraId);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED)
            ->whereNull('deleted_at');
    }

    public function scopeProtected(Builder $query): Builder
    {
        return $query->where('is_protected', true);
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->where('is_protected', false)
            ->whereNull('deleted_at');
    }

    public function scopeBetween(
        Builder $query,
        CarbonInterface $from,
        CarbonInterface $to
    ): Builder {
        return $query
            ->where('started_at', '<', $to)
            ->where(function (Builder $query) use ($from) {
                $query->where('ended_at', '>', $from)
                    ->orWhereNull('ended_at');
            });
    }

    public function scopeAtTime(
        Builder $query,
        CarbonInterface $time
    ): Builder {
        return $query
            ->where('started_at', '<=', $time)
            ->where(function (Builder $query) use ($time) {
                $query->where('ended_at', '>', $time)
                    ->orWhereNull('ended_at');
            });
    }

    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        return $query->whereHas(
            'camera',
            fn(Builder $query) => $query->accessibleBy($user)
        );
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('started_at')
            ->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isAvailable(): bool
    {
        return $this->isCompleted()
            && $this->deleted_at === null;
    }

    public function isExpired(): bool
    {
        return ! $this->is_protected
            && $this->expires_at !== null
            && $this->expires_at->lte(now());
    }

    public function canBeAccessedBy(User $user): bool
    {
        return $this->camera?->canBeAccessedBy($user)
            ?? false;
    }

    public function protect(): void
    {
        $this->update([
            'is_protected' => true,
        ]);
    }

    public function unprotect(): void
    {
        $this->update([
            'is_protected' => false,
        ]);
    }

    public function markCompleted(
        CarbonInterface $endedAt,
        int $sizeBytes,
        ?int $durationMs = null
    ): void {
        if ($endedAt->lt($this->started_at)) {
            throw new \InvalidArgumentException(
                'La fecha de finalización no puede ser anterior al inicio.'
            );
        }

        $retentionDays = $this->recordingPolicy?->retention_days ?? 7;

        $this->update([
            'status' => self::STATUS_COMPLETED,
            'ended_at' => $endedAt,
            'duration_ms' => $durationMs ?? (int) round(
                $this->started_at->diffInMilliseconds($endedAt)
            ),
            'size_bytes' => $sizeBytes,
            'expires_at' => $this->expires_at
                ?? $endedAt->copy()->addDays($retentionDays),
            'error_message' => null,
        ]);
    }

    public function markFailed(?string $error = null): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $error,
        ]);
    }

    public function markMissing(): void
    {
        $this->update([
            'status' => self::STATUS_MISSING,
        ]);
    }

    public function markDeleted(): void
    {
        $this->update([
            'status' => self::STATUS_DELETED,
            'deleted_at' => now(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getDurationSecondsAttribute(): ?float
    {
        if ($this->duration_ms === null) {
            return null;
        }

        return $this->duration_ms / 1000;
    }

    public function getDurationLabelAttribute(): ?string
    {
        if ($this->duration_ms === null) {
            return null;
        }

        $seconds = (int) floor($this->duration_ms / 1000);

        return sprintf(
            '%02d:%02d:%02d',
            intdiv($seconds, 3600),
            intdiv($seconds % 3600, 60),
            $seconds % 60
        );
    }

    public function getSizeMbAttribute(): float
    {
        return round($this->size_bytes / 1000000, 2);
    }

    public function getSizeGbAttribute(): float
    {
        return round($this->size_bytes / 1000000000, 2);
    }

    public function getResolutionAttribute(): ?string
    {
        if (! $this->width || ! $this->height) {
            return null;
        }

        return $this->width . 'x' . $this->height;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_RECORDING => 'Grabando',
            self::STATUS_PROCESSING => 'Procesando',
            self::STATUS_COMPLETED => 'Disponible',
            self::STATUS_FAILED => 'Error',
            self::STATUS_MISSING => 'Archivo no encontrado',
            self::STATUS_DELETED => 'Eliminada',
            default => 'Desconocido',
        };
    }
}
