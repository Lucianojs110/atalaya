<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class DeviceEvent extends Model
{
    use HasFactory;

    public const TYPE_MOTION = 'motion';
    public const TYPE_PERSON = 'person';
    public const TYPE_VEHICLE = 'vehicle';
    public const TYPE_LINE_CROSSING = 'line_crossing';
    public const TYPE_INTRUSION = 'intrusion';
    public const TYPE_TAMPERING = 'tampering';
    public const TYPE_VIDEO_LOSS = 'video_loss';
    public const TYPE_DEVICE_OFFLINE = 'device_offline';
    public const TYPE_DEVICE_ONLINE = 'device_online';
    public const TYPE_ALARM_INPUT = 'alarm_input';
    public const TYPE_STORAGE_ERROR = 'storage_error';

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_CRITICAL = 'critical';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'device_id',
        'camera_id',
        'uuid',
        'external_event_id',
        'type',
        'source',
        'severity',
        'title',
        'description',
        'started_at',
        'ended_at',
        'received_at',
        'snapshot_path',
        'status',
        'acknowledged_by',
        'acknowledged_at',
        'payload',
        'metadata',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'received_at' => 'datetime',
            'acknowledged_at' => 'datetime',

            'payload' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DeviceEvent $event) {
            if (blank($event->uuid)) {
                $event->uuid = (string) Str::uuid();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function notifications(): HasMany
    {
        return $this->hasMany(DeviceEventNotification::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'acknowledged_by'
        );
    }

    public function recordingJobs(): HasMany
    {
        return $this->hasMany(RecordingJob::class);
    }

    public function recordings(): HasManyThrough
    {
        return $this->hasManyThrough(
            Recording::class,
            RecordingJob::class,
            'device_event_id',
            'recording_job_id',
            'id',
            'id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeEnded(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ENDED);
    }

    public function scopeUnacknowledged(Builder $query): Builder
    {
        return $query->whereNull('acknowledged_at');
    }

    public function scopeAcknowledged(Builder $query): Builder
    {
        return $query->whereNotNull('acknowledged_at');
    }

    public function scopeCritical(Builder $query): Builder
    {
        return $query->where('severity', self::SEVERITY_CRITICAL);
    }

    public function scopeOfType(
        Builder $query,
        string $type
    ): Builder {
        return $query->where('type', $type);
    }

    public function scopeForDevice(
        Builder $query,
        int $deviceId
    ): Builder {
        return $query->where('device_id', $deviceId);
    }

    public function scopeForCamera(
        Builder $query,
        int $cameraId
    ): Builder {
        return $query->where('camera_id', $cameraId);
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

    public function scopeRecent(
        Builder $query,
        int $hours = 24
    ): Builder {
        return $query->where(
            'started_at',
            '>=',
            now()->subHours($hours)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isCritical(): bool
    {
        return $this->severity === self::SEVERITY_CRITICAL;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }

    public function acknowledge(User $user): void
    {
        $this->update([
            'acknowledged_by' => $user->id,
            'acknowledged_at' => now(),
        ]);
    }

    public function markEnded(
        ?CarbonInterface $endedAt = null
    ): void {
        $endedAt ??= now();

        if ($endedAt->lt($this->started_at)) {
            throw new \InvalidArgumentException(
                'La finalización no puede ser anterior al inicio.'
            );
        }

        $this->update([
            'status' => self::STATUS_ENDED,
            'ended_at' => $endedAt,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Grabaciones disponibles del evento
    |--------------------------------------------------------------------------
    */

    public function availableRecordings(): HasManyThrough
    {
        return $this->recordings()
            ->where(
                'recordings.status',
                Recording::STATUS_COMPLETED
            )
            ->whereNull('recordings.deleted_at')
            ->where(function (Builder $query) {
                $query
                    ->where('recordings.is_protected', true)
                    ->orWhereNull('recordings.expires_at')
                    ->orWhere('recordings.expires_at', '>', now());
            })
            ->where('recordings.camera_id', $this->camera_id)
            ->orderBy('recordings.started_at')
            ->orderBy('recordings.id');
    }

    /*
    |--------------------------------------------------------------------------
    | Grabaciones relacionadas por fecha y hora
    |--------------------------------------------------------------------------
    */

    public function relatedRecordings(): Builder
    {
        $query = Recording::query()->available();

        if (! $this->camera_id) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->forCamera($this->camera_id)
            ->between(
                $this->started_at,
                $this->ended_at ?? now()
            )
            ->ordered();
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_MOTION => 'Movimiento',
            self::TYPE_PERSON => 'Persona detectada',
            self::TYPE_VEHICLE => 'Vehículo detectado',
            self::TYPE_LINE_CROSSING => 'Cruce de línea',
            self::TYPE_INTRUSION => 'Intrusión',
            self::TYPE_TAMPERING => 'Manipulación de cámara',
            self::TYPE_VIDEO_LOSS => 'Pérdida de video',
            self::TYPE_DEVICE_OFFLINE => 'Dispositivo desconectado',
            self::TYPE_DEVICE_ONLINE => 'Dispositivo conectado',
            self::TYPE_ALARM_INPUT => 'Entrada de alarma',
            self::TYPE_STORAGE_ERROR => 'Error de almacenamiento',
            default => ucfirst($this->type),
        };
    }

    public function getSeverityLabelAttribute(): string
    {
        return match ($this->severity) {
            self::SEVERITY_INFO => 'Información',
            self::SEVERITY_WARNING => 'Advertencia',
            self::SEVERITY_CRITICAL => 'Crítico',
            default => 'Desconocido',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Activo',
            self::STATUS_ENDED => 'Finalizado',
            default => 'Desconocido',
        };
    }

    public function getDurationSecondsAttribute(): ?float
    {
        if (! $this->ended_at) {
            return null;
        }

        return $this->started_at->diffInSeconds(
            $this->ended_at
        );
    }
}
