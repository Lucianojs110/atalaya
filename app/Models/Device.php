<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
    public const CONNECTION_P2P = 'p2p';
    public const CONNECTION_AUTO_REGISTER = 'auto_register';

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    public const P2P_DISCONNECTED = 'disconnected';
    public const P2P_CONNECTING = 'connecting';
    public const P2P_CONNECTED = 'connected';
    public const P2P_ERROR = 'error';

    protected $fillable = [
        'site_id',
        'gateway_id',
        'cloud_account_id',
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

        // P2P
        'p2p_status',
        'p2p_desired_connected',
        'p2p_local_port',
        'p2p_container_name',
        'p2p_connected_at',
        'p2p_last_checked_at',
        'p2p_last_error',

        // Capacidades
        'channels_count',
        'supports_onvif',
        'supports_events',
        'supports_playback',
        'settings',

        // Estado general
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

            // P2P
            'p2p_desired_connected' => 'boolean',
            'p2p_local_port' => 'integer',
            'p2p_connected_at' => 'datetime',
            'p2p_last_checked_at' => 'datetime',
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

    public function cloudAccount(): BelongsTo
    {
        return $this->belongsTo(CloudAccount::class);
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

    public function webhook(): HasOne
    {
        return $this->hasOne(DeviceWebhook::class);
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

    public function scopeP2p(Builder $query): Builder
    {
        return $query->where(
            'connection_type',
            self::CONNECTION_P2P
        );
    }

    public function scopeHikConnect(Builder $query): Builder
    {
        return $query
            ->where('connection_type', self::CONNECTION_P2P)
            ->where('brand', self::BRAND_HIKVISION)
            ->whereHas('cloudAccount', function (Builder $query) {
                $query->hikConnect()->active();
            });
    }

    public function scopeEzviz(Builder $query): Builder
    {
        return $query
            ->where('connection_type', self::CONNECTION_P2P)
            ->where('brand', self::BRAND_EZVIZ)
            ->whereHas('cloudAccount', function (Builder $query) {
                $query->ezviz()->active();
            });
    }

    public function scopeP2pConnected(Builder $query): Builder
    {
        return $query->p2p()->where(
            'p2p_status',
            self::P2P_CONNECTED
        );
    }

    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        return $query->whereHas(
            'site',
            function (Builder $query) use ($user) {

                $query->accessibleBy($user);

                if (! $user->hasRole('super_admin')) {
                    $query->active();
                }
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos generales
    |--------------------------------------------------------------------------
    */

    public function hasActiveWebhook(): bool
    {
        return $this->webhook?->isEnabled() ?? false;
    }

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

    public function isDahua(): bool
    {
        return $this->brand === self::BRAND_DAHUA;
    }

    public function isHikvision(): bool
    {
        return $this->brand === self::BRAND_HIKVISION;
    }

    public function isEzviz(): bool
    {
        return $this->brand === self::BRAND_EZVIZ;
    }

    public function usesDirectConnection(): bool
    {
        return $this->connection_type === self::CONNECTION_DIRECT;
    }

    public function usesVpn(): bool
    {
        return $this->connection_type === self::CONNECTION_VPN;
    }

    public function usesP2p(): bool
    {
        return $this->connection_type === self::CONNECTION_P2P;
    }

    public function usesHikConnect(): bool
    {
        return $this->usesP2p()
            && $this->isHikvision()
            && $this->cloud_account_id !== null;
    }

    public function usesEzviz(): bool
    {
        return $this->usesP2p()
            && $this->isEzviz()
            && $this->cloud_account_id !== null;
    }

    public function usesDahuaP2p(): bool
    {
        return $this->usesP2p()
            && $this->isDahua();
    }

    public function isHikConnectConfigured(): bool
    {
        return $this->usesHikConnect()
            && filled($this->serial_number)
            && $this->cloudAccount?->is_active
            && $this->cloudAccount?->isHikConnect()
            && $this->cloudAccount?->hasCredentials();
    }

    public function isEzvizConfigured(): bool
    {
        return $this->usesEzviz()
            && filled($this->serial_number)
            && $this->cloudAccount?->is_active
            && $this->cloudAccount?->isEzviz()
            && $this->cloudAccount?->hasCredentials();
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
    | Métodos P2P
    |--------------------------------------------------------------------------
    */

    public function supportsP2p(): bool
    {
        return $this->isDahua();
    }

    public function hasP2pCredentials(): bool
    {
        return filled($this->serial_number)
            && filled($this->username)
            && filled($this->password);
    }

    public function isP2pConfigured(): bool
    {
        return $this->usesP2p()
            && $this->supportsP2p()
            && $this->hasP2pCredentials();
    }

    public function isP2pConnected(): bool
    {
        return $this->usesP2p()
            && $this->p2p_status === self::P2P_CONNECTED;
    }

    public function isP2pConnecting(): bool
    {
        return $this->usesP2p()
            && $this->p2p_status === self::P2P_CONNECTING;
    }

    public function wantsP2pConnection(): bool
    {
        return $this->usesP2p()
            && $this->p2p_desired_connected;
    }

    public function shouldMaintainP2pConnection(): bool
    {
        return $this->is_active
            && $this->isP2pConfigured()
            && $this->wantsP2pConnection();
    }

    public function needsP2pReconnect(): bool
    {
        return $this->shouldMaintainP2pConnection()
            && in_array($this->p2p_status, [
                self::P2P_DISCONNECTED,
                self::P2P_ERROR,
            ], true);
    }

    public function requestP2pConnection(): void
    {
        $this->update([
            'p2p_desired_connected' => true,
        ]);
    }

    public function requestP2pDisconnection(): void
    {
        $this->update([
            'p2p_desired_connected' => false,
        ]);
    }

    public function markP2pConnecting(): void
    {
        $this->update([
            'p2p_status' => self::P2P_CONNECTING,
            'p2p_last_checked_at' => now(),
            'p2p_last_error' => null,
        ]);
    }

    public function markP2pConnected(): void
    {
        $this->update([
            'p2p_status' => self::P2P_CONNECTED,
            'p2p_connected_at' => now(),
            'p2p_last_checked_at' => now(),
            'p2p_last_error' => null,
        ]);
    }

    public function markP2pDisconnected(): void
    {
        $this->update([
            'p2p_status' => self::P2P_DISCONNECTED,
            'p2p_connected_at' => null,
            'p2p_last_checked_at' => now(),
            'p2p_last_error' => null,
        ]);
    }

    public function markP2pError(?string $error = null): void
    {
        $this->update([
            'p2p_status' => self::P2P_ERROR,
            'p2p_last_checked_at' => now(),
            'p2p_last_error' => $error,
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
            self::CONNECTION_P2P => 'P2P Cloud',
            self::CONNECTION_AUTO_REGISTER => 'Registro activo',
            default => 'Desconocido',
        };
    }

    public function scopeAutoRegister(Builder $query): Builder
    {
        return $query->where(
            'connection_type',
            self::CONNECTION_AUTO_REGISTER
        );
    }

    public function getP2pStatusLabelAttribute(): string
    {
        return match ($this->p2p_status) {
            self::P2P_DISCONNECTED => 'Desconectado',
            self::P2P_CONNECTING => 'Conectando',
            self::P2P_CONNECTED => 'Conectado',
            self::P2P_ERROR => 'Error',
            default => 'Sin comprobar',
        };
    }

    public function scopeP2pDesiredConnected(
        Builder $query
    ): Builder {
        return $query->p2p()
            ->where('p2p_desired_connected', true);
    }

    public function scopeP2pNeedsReconnect(
        Builder $query
    ): Builder {
        return $query->active()
            ->p2pDesiredConnected()
            ->whereIn('p2p_status', [
                self::P2P_DISCONNECTED,
                self::P2P_ERROR,
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos Auto Register
    |--------------------------------------------------------------------------
    */

    public function usesAutoRegister(): bool
    {
        return $this->connection_type === self::CONNECTION_AUTO_REGISTER;
    }

    public function supportsAutoRegister(): bool
    {
        return $this->isDahua();
    }

    public function usesDahuaAutoRegister(): bool
    {
        return $this->usesAutoRegister()
            && $this->isDahua();
    }

    public function isAutoRegisterConfigured(): bool
    {
        return $this->usesAutoRegister()
            && $this->supportsAutoRegister()
            && $this->exists
            && filled($this->username)
            && filled($this->password);
    }

    public function getAutoRegisterIdAttribute(): ?string
    {
        if (! $this->exists) {
            return null;
        }

        return 'atalaya-dvr-' . $this->id;
    }

    public function isAutoRegisterConnected(): bool
    {
        return $this->usesAutoRegister()
            && $this->isOnline();
    }
}
