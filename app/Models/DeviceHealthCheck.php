<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceHealthCheck extends Model
{
    use HasFactory;

    public $timestamps = false;

    public const TYPE_RTSP = 'rtsp';
    public const TYPE_HTTP = 'http';
    public const TYPE_ONVIF = 'onvif';
    public const TYPE_TCP = 'tcp';
    public const TYPE_PING = 'ping';

    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';
    public const STATUS_TIMEOUT = 'timeout';

    protected $fillable = [
        'device_id',
        'check_type',
        'status',
        'is_reachable',
        'response_time_ms',
        'error_code',
        'error_message',
        'details',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_reachable' => 'boolean',
            'response_time_ms' => 'integer',
            'details' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForDevice(
        Builder $query,
        int $deviceId
    ): Builder {
        return $query->where('device_id', $deviceId);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ONLINE)
            ->where('is_reachable', true);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('is_reachable', false)
                ->orWhereIn('status', [
                    self::STATUS_OFFLINE,
                    self::STATUS_ERROR,
                    self::STATUS_TIMEOUT,
                ]);
        });
    }

    public function scopeOfType(
        Builder $query,
        string $type
    ): Builder {
        return $query->where('check_type', $type);
    }

    public function scopeRecent(
        Builder $query,
        int $hours = 24
    ): Builder {
        return $query->where(
            'checked_at',
            '>=',
            now()->subHours($hours)
        );
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('checked_at')
            ->orderByDesc('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isSuccessful(): bool
    {
        return $this->is_reachable
            && $this->status === self::STATUS_ONLINE;
    }

    public function hasFailed(): bool
    {
        return ! $this->isSuccessful();
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ONLINE => 'Conexión correcta',
            self::STATUS_OFFLINE => 'Sin conexión',
            self::STATUS_ERROR => 'Error de conexión',
            self::STATUS_TIMEOUT => 'Tiempo de espera agotado',
            default => 'Desconocido',
        };
    }

    public function getCheckTypeLabelAttribute(): string
    {
        return strtoupper($this->check_type);
    }

    public function getResponseTimeLabelAttribute(): ?string
    {
        if ($this->response_time_ms === null) {
            return null;
        }

        return $this->response_time_ms . ' ms';
    }
}
