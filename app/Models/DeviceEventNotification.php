<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DeviceEventNotification extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'device_event_id',
        'camera_protection_recipient_id',
        'user_id',
        'uuid',
        'channel',
        'destination',
        'subject',
        'message',
        'snapshot_path',
        'status',
        'attempts',
        'last_attempt_at',
        'next_attempt_at',
        'sent_at',
        'failed_at',
        'last_error',
        'provider_message_id',
        'metadata',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (
            DeviceEventNotification $notification
        ) {
            if (blank($notification->uuid)) {
                $notification->uuid = (string) Str::uuid();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function event(): BelongsTo
    {
        return $this->belongsTo(
            DeviceEvent::class,
            'device_event_id'
        );
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(
            CameraProtectionRecipient::class,
            'camera_protection_recipient_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopePending(Builder $query): Builder
    {
        return $query->where(
            'status',
            self::STATUS_PENDING
        );
    }

    public function scopeProcessing(Builder $query): Builder
    {
        return $query->where(
            'status',
            self::STATUS_PROCESSING
        );
    }

    public function scopeSent(Builder $query): Builder
    {
        return $query->where(
            'status',
            self::STATUS_SENT
        );
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where(
            'status',
            self::STATUS_FAILED
        );
    }

    public function scopeReadyToSend(
        Builder $query
    ): Builder {
        return $query
            ->pending()
            ->where(function (Builder $query) {
                $query
                    ->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Estados
    |--------------------------------------------------------------------------
    */

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function markProcessing(): bool
    {
        $updated = static::query()
            ->whereKey($this->getKey())
            ->readyToSend()
            ->increment('attempts', 1, [
                'status' => self::STATUS_PROCESSING,
                'last_attempt_at' => now(),
                'next_attempt_at' => null,
            ]);

        if ($updated === 0) {
            return false;
        }

        $this->refresh();

        return true;
    }

    public function markSent(
        ?string $providerMessageId = null
    ): bool {
        $updated = static::query()
            ->whereKey($this->getKey())
            ->processing()
            ->update([
                'status' => self::STATUS_SENT,
                'provider_message_id' => $providerMessageId,
                'sent_at' => now(),
                'failed_at' => null,
                'next_attempt_at' => null,
                'last_error' => null,
            ]);

        $this->refresh();

        return $updated > 0;
    }

    public function markFailed(
        string $error,
        ?int $retryAfterSeconds = null
    ): bool {
        $retry = $retryAfterSeconds !== null
            && $retryAfterSeconds > 0;

        $updated = static::query()
            ->whereKey($this->getKey())
            ->processing()
            ->update([
                'status' => $retry
                    ? self::STATUS_PENDING
                    : self::STATUS_FAILED,

                'failed_at' => now(),

                'next_attempt_at' => $retry
                    ? now()->addSeconds($retryAfterSeconds)
                    : null,

                'last_error' => $error,
            ]);

        $this->refresh();

        return $updated > 0;
    }

    public function cancel(
        ?string $reason = null
    ): bool {
        $updated = static::query()
            ->whereKey($this->getKey())
            ->whereIn('status', [
                self::STATUS_PENDING,
                self::STATUS_FAILED,
            ])
            ->update([
                'status' => self::STATUS_CANCELLED,
                'next_attempt_at' => null,
                'last_error' => $reason,
            ]);

        $this->refresh();

        return $updated > 0;
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pendiente',
            self::STATUS_PROCESSING => 'Procesando',
            self::STATUS_SENT => 'Enviada',
            self::STATUS_FAILED => 'Fallida',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Desconocido',
        };
    }

    public function getChannelLabelAttribute(): string
    {
        return CameraProtectionRecipient::availableChannels()[$this->channel] ?? ucfirst($this->channel);
    }
}
