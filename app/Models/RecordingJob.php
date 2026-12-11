<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RecordingJob extends Model
{
    use HasFactory;

    public const TYPE_CONTINUOUS = 'continuous';
    public const TYPE_EVENT = 'event';
    public const TYPE_SCHEDULED = 'scheduled';
    public const TYPE_MANUAL = 'manual';

    public const ENGINE_MEDIAMTX = 'mediamtx';
    public const ENGINE_FFMPEG = 'ffmpeg';

    public const STATUS_PENDING = 'pending';
    public const STATUS_STARTING = 'starting';
    public const STATUS_RUNNING = 'running';
    public const STATUS_STOPPING = 'stopping';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RETRYING = 'retrying';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'camera_id',
        'camera_stream_id',
        'recording_policy_id',
        'storage_location_id',
        'device_event_id',
        'requested_by',
        'uuid',
        'type',
        'engine',
        'process_id',
        'worker_name',
        'engine_reference',
        'status',
        'scheduled_at',
        'started_at',
        'ended_at',
        'stop_requested_at',
        'last_heartbeat_at',
        'last_segment_at',
        'segments_count',
        'total_bytes',
        'attempts',
        'max_attempts',
        'next_retry_at',
        'last_error',
        'log_path',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'process_id' => 'integer',
            'segments_count' => 'integer',
            'total_bytes' => 'integer',
            'attempts' => 'integer',
            'max_attempts' => 'integer',

            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'stop_requested_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'last_segment_at' => 'datetime',
            'next_retry_at' => 'datetime',

            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (RecordingJob $job) {
            if (blank($job->uuid)) {
                $job->uuid = (string) Str::uuid();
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

    public function recordingPolicy(): BelongsTo
    {
        return $this->belongsTo(RecordingPolicy::class);
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class);
    }

    public function deviceEvent(): BelongsTo
    {
        return $this->belongsTo(DeviceEvent::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'requested_by'
        );
    }

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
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

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_RUNNING);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            self::STATUS_STARTING,
            self::STATUS_RUNNING,
            self::STATUS_STOPPING,
        ]);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeReadyToStart(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PENDING)
            ->whereNull('stop_requested_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where(function (Builder $query) {
                $query->whereNull('scheduled_at')
                    ->orWhere('scheduled_at', '<=', now());
            });
    }

    public function scopeReadyToRetry(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_RETRYING)
            ->whereNull('stop_requested_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where(function (Builder $query) {
                $query->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            });
    }

    public function scopeStale(
        Builder $query,
        int $seconds = 120
    ): Builder {
        $threshold = now()->subSeconds($seconds);

        return $query
            ->whereIn('status', [
                self::STATUS_STARTING,
                self::STATUS_RUNNING,
            ])
            ->where(function (Builder $query) use ($threshold) {
                $query->where('last_heartbeat_at', '<', $threshold)
                    ->orWhere(function (Builder $query) use ($threshold) {
                        $query->whereNull('last_heartbeat_at')
                            ->where('updated_at', '<', $threshold);
                    });
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    public function isActive(): bool
    {
        return in_array($this->status, [
            self::STATUS_STARTING,
            self::STATUS_RUNNING,
            self::STATUS_STOPPING,
        ], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ], true);
    }

    public function canRetry(): bool
    {
        return $this->attempts < $this->max_attempts
            && $this->stop_requested_at === null
            && ! in_array($this->status, [
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ], true);
    }

    public function isStopRequested(): bool
    {
        return $this->stop_requested_at !== null;
    }

    public function markStarting(): bool
    {
        $updated = static::query()
            ->whereKey($this->id)
            ->whereIn('status', [
                self::STATUS_PENDING,
                self::STATUS_RETRYING,
            ])
            ->whereNull('stop_requested_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->increment('attempts', 1, [
                'status' => self::STATUS_STARTING,
                'last_heartbeat_at' => now(),
                'next_retry_at' => null,
                'ended_at' => null,
                'process_id' => null,
            ]);

        $this->refresh();

        return $updated === 1;
    }

    public function markRunning(
        ?int $processId = null,
        ?string $engineReference = null
    ): void {
        $this->update([
            'status' => self::STATUS_RUNNING,
            'process_id' => $processId,
            'engine_reference' => $engineReference,
            'started_at' => $this->started_at ?? now(),
            'last_heartbeat_at' => now(),
            'last_error' => null,
            'next_retry_at' => null,
        ]);
    }

    public function heartbeat(): void
    {
        $this->update([
            'last_heartbeat_at' => now(),
        ]);
    }

    public function registerSegment(int $sizeBytes): void
    {
        if ($sizeBytes < 0) {
            throw new \InvalidArgumentException(
                'El tamaño del segmento no puede ser negativo.'
            );
        }

        static::query()
            ->whereKey($this->id)
            ->incrementEach([
                'segments_count' => 1,
                'total_bytes' => $sizeBytes,
            ], [
                'last_segment_at' => now(),
                'last_heartbeat_at' => now(),
            ]);

        $this->refresh();
    }

    public function requestStop(): void
    {
        if ($this->isFinished()) {
            return;
        }

        if (in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_RETRYING,
        ], true)) {
            $this->update([
                'status' => self::STATUS_CANCELLED,
                'stop_requested_at' => now(),
                'ended_at' => now(),
                'next_retry_at' => null,
            ]);

            return;
        }

        $this->update([
            'status' => self::STATUS_STOPPING,
            'stop_requested_at' => now(),
        ]);
    }

    public function markCompleted(): void
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'ended_at' => now(),
            'process_id' => null,
            'next_retry_at' => null,
            'last_error' => null,
        ]);
    }

    public function markFailed(?string $error = null): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'ended_at' => now(),
            'process_id' => null,
            'next_retry_at' => null,
            'last_error' => $error,
        ]);
    }

    public function scheduleRetry(
        int $delaySeconds = 30,
        ?string $error = null
    ): void {
        if (! $this->canRetry()) {
            $this->markFailed($error);

            return;
        }

        $this->update([
            'status' => self::STATUS_RETRYING,
            'next_retry_at' => now()->addSeconds(
                max(0, $delaySeconds)
            ),
            'process_id' => null,
            'last_error' => $error,
        ]);
    }

    public function markCancelled(): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'ended_at' => now(),
            'process_id' => null,
            'next_retry_at' => null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getTotalMbAttribute(): float
    {
        return round($this->total_bytes / 1000000, 2);
    }

    public function getTotalGbAttribute(): float
    {
        return round($this->total_bytes / 1000000000, 2);
    }

    public function getDurationSecondsAttribute(): ?float
    {
        if (! $this->started_at) {
            return null;
        }

        return $this->started_at->diffInSeconds(
            $this->ended_at ?? now()
        );
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pendiente',
            self::STATUS_STARTING => 'Iniciando',
            self::STATUS_RUNNING => 'Grabando',
            self::STATUS_STOPPING => 'Deteniendo',
            self::STATUS_COMPLETED => 'Finalizada',
            self::STATUS_FAILED => 'Error',
            self::STATUS_RETRYING => 'Reintentando',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Desconocido',
        };
    }
}
