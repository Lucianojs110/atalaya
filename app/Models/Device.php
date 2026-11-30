<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Device extends Model
{
    use HasFactory, SoftDeletes;

    /*
    |--------------------------------------------------------------------------
    | Constantes
    |--------------------------------------------------------------------------
    */

    public const TYPE_DVR = 'dvr';
    public const TYPE_NVR = 'nvr';
    public const TYPE_IP_CAMERA = 'ip_camera';

    public const BRAND_HIKVISION = 'hikvision';
    public const BRAND_DAHUA = 'dahua';
    public const BRAND_EZVIZ = 'ezviz';
    public const BRAND_GENERIC = 'generic';

    public const CONNECTION_DIRECT = 'direct';
    public const CONNECTION_VPN = 'vpn';

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'site_id',
        'gateway_id',
        'name',
        'type',
        'brand',
        'model',
        'serial_number',
        'firmware_version',
        'connection_type',
        'host',
        'local_ip',
        'rtsp_port',
        'http_port',
        'https_port',
        'onvif_port',
        'sdk_port',
        'username',
        'password',
        'channels_count',
        'supports_onvif',
        'supports_events',
        'supports_playback',
        'settings',
        'status',
        'is_active',
        'last_seen_at',
        'last_checked_at',
        'last_error',
        'notes',
    ];

    protected $hidden = [
        'username',
        'password',
    ];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'password' => 'encrypted',

            'rtsp_port' => 'integer',
            'http_port' => 'integer',
            'https_port' => 'integer',
            'onvif_port' => 'integer',
            'sdk_port' => 'integer',

            'channels_count' => 'integer',

            'supports_onvif' => 'boolean',
            'supports_events' => 'boolean',
            'supports_playback' => 'boolean',

            'settings' => 'array',
            'is_active' => 'boolean',

            'last_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class);
    }

    public function cameras(): HasMany
    {
        return $this->hasMany(Camera::class);
    }

    public function streams(): HasManyThrough
    {
        return $this->hasManyThrough(
            CameraStream::class,
            Camera::class
        );
    }

    public function healthChecks(): HasMany
    {
        return $this->hasMany(DeviceHealthCheck::class);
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

    public function scopeForSite(
        Builder $query,
        int $siteId
    ): Builder {
        return $query->where('site_id', $siteId);
    }

    public function scopeOfType(
        Builder $query,
        string $type
    ): Builder {
        return $query->where('type', $type);
    }

    public function scopeOfBrand(
        Builder $query,
        string $brand
    ): Builder {
        return $query->where('brand', $brand);
    }
    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        return $query->whereHas('site', function (Builder $query) use ($user) {

            $query->accessibleBy($user);

            if (! $user->hasRole('super_admin')) {
                $query->active();
            }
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

    public function isDvr(): bool
    {
        return $this->type === self::TYPE_DVR;
    }

    public function isNvr(): bool
    {
        return $this->type === self::TYPE_NVR;
    }

    public function isIpCamera(): bool
    {
        return $this->type === self::TYPE_IP_CAMERA;
    }

    public function usesVpn(): bool
    {
        return $this->connection_type === self::CONNECTION_VPN;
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
    | Etiquetas
    |--------------------------------------------------------------------------
    */

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_DVR => 'DVR',
            self::TYPE_NVR => 'NVR',
            self::TYPE_IP_CAMERA => 'Cámara IP',
            default => 'Desconocido',
        };
    }

    public function getBrandLabelAttribute(): string
    {
        return match ($this->brand) {
            self::BRAND_HIKVISION => 'Hikvision',
            self::BRAND_DAHUA => 'Dahua',
            self::BRAND_EZVIZ => 'EZVIZ',
            self::BRAND_GENERIC => 'Genérico',
            default => ucfirst($this->brand),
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

    public function getConnectionTypeLabelAttribute(): string
    {
        return match ($this->connection_type) {
            self::CONNECTION_DIRECT => 'Conexión directa',
            self::CONNECTION_VPN => 'VPN',
            default => 'Desconocido',
        };
    }
}
