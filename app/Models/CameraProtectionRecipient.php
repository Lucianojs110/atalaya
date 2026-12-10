<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CameraProtectionRecipient extends Model
{
    use HasFactory;

    public const CHANNEL_WHATSAPP = 'whatsapp';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_PUSH = 'push';
    public const CHANNEL_DATABASE = 'database';
    public const CHANNEL_WEBHOOK = 'webhook';

    protected $fillable = [
        'camera_protection_setting_id',
        'user_id',
        'name',
        'channel',
        'destination',
        'is_active',
        'settings',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'settings' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function protectionSetting(): BelongsTo
    {
        return $this->belongsTo(
            CameraProtectionSetting::class,
            'camera_protection_setting_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(
            DeviceEventNotification::class,
            'camera_protection_recipient_id'
        );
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

    public function scopeForChannel(
        Builder $query,
        string $channel
    ): Builder {
        return $query->where('channel', $channel);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isWhatsApp(): bool
    {
        return $this->channel === self::CHANNEL_WHATSAPP;
    }

    public function isEmail(): bool
    {
        return $this->channel === self::CHANNEL_EMAIL;
    }

    public function isPush(): bool
    {
        return $this->channel === self::CHANNEL_PUSH;
    }

    public function isDatabase(): bool
    {
        return $this->channel === self::CHANNEL_DATABASE;
    }

    public function isWebhook(): bool
    {
        return $this->channel === self::CHANNEL_WEBHOOK;
    }

    public function resolveDestination(): ?string
    {
        if (filled($this->destination)) {
            return $this->destination;
        }

        return match ($this->channel) {
            self::CHANNEL_EMAIL => $this->user?->email,

            self::CHANNEL_DATABASE,
            self::CHANNEL_PUSH => $this->user
                ? (string) $this->user->id
                : null,

            default => null,
        };
    }

    public static function availableChannels(): array
    {
        return [
            self::CHANNEL_WHATSAPP => 'WhatsApp',
            self::CHANNEL_EMAIL => 'Correo electrónico',
            self::CHANNEL_PUSH => 'Notificación push',
            self::CHANNEL_DATABASE => 'Notificación interna',
            self::CHANNEL_WEBHOOK => 'Webhook',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getChannelLabelAttribute(): string
    {
        return self::availableChannels()[$this->channel]
            ?? ucfirst($this->channel);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name
            ?? $this->user?->name
            ?? $this->destination
            ?? 'Destinatario';
    }
}
