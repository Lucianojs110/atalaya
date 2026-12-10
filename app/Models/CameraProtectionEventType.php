<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraProtectionEventType extends Model
{
    use HasFactory;

    protected $fillable = [
        'camera_protection_setting_id',
        'event_type',
        'is_enabled',
        'notify',
        'trigger_siren',
        'trigger_recording',
        'cooldown_seconds',
    ];

    protected $attributes = [
        'is_enabled' => true,
        'notify' => true,
        'trigger_siren' => false,
        'trigger_recording' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'notify' => 'boolean',
            'trigger_siren' => 'boolean',
            'trigger_recording' => 'boolean',
            'cooldown_seconds' => 'integer',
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

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function scopeOfType(
        Builder $query,
        string $type
    ): Builder {
        return $query->where('event_type', $type);
    }

    public function scopeNotifiable(Builder $query): Builder
    {
        return $query
            ->enabled()
            ->where('notify', true);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function shouldNotify(): bool
    {
        return $this->is_enabled && $this->notify;
    }

    public function shouldTriggerSiren(): bool
    {
        return $this->is_enabled
            && $this->trigger_siren
            && ($this->protectionSetting?->auto_siren ?? false);
    }

    public function shouldTriggerRecording(): bool
    {
        return $this->is_enabled
            && $this->trigger_recording;
    }

    public function effectiveCooldownSeconds(): int
    {
        return $this->cooldown_seconds
            ?? $this->protectionSetting?->cooldown_seconds
            ?? 60;
    }

    /*
    |--------------------------------------------------------------------------
    | Tipos disponibles
    |--------------------------------------------------------------------------
    */

    public static function availableTypes(): array
    {
        return [
            DeviceEvent::TYPE_MOTION => 'Movimiento',
            DeviceEvent::TYPE_PERSON => 'Personas',
            DeviceEvent::TYPE_VEHICLE => 'Vehículos',
            DeviceEvent::TYPE_LINE_CROSSING => 'Cruce de línea',
            DeviceEvent::TYPE_INTRUSION => 'Intrusión',
            DeviceEvent::TYPE_TAMPERING => 'Manipulación de cámara',
            DeviceEvent::TYPE_VIDEO_LOSS => 'Pérdida de video',
            DeviceEvent::TYPE_DEVICE_OFFLINE => 'Dispositivo desconectado',
            DeviceEvent::TYPE_DEVICE_ONLINE => 'Dispositivo conectado',
            DeviceEvent::TYPE_ALARM_INPUT => 'Entrada de alarma',
            DeviceEvent::TYPE_STORAGE_ERROR => 'Error de almacenamiento',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getEventTypeLabelAttribute(): string
    {
        return self::availableTypes()[$this->event_type]
            ?? ucfirst($this->event_type);
    }
}
