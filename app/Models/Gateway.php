<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gateway extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_WIREGUARD = 'wireguard';
    public const TYPE_OPENVPN = 'openvpn';
    public const TYPE_OTHER = 'other';

    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'site_id',
        'name',
        'type',
        'brand',
        'model',
        'serial_number',
        'vpn_ip',
        'local_subnet',
        'virtual_subnet',
        'public_key',
        'endpoint',
        'settings',
        'status',
        'is_active',
        'last_seen_at',
        'last_handshake_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_handshake_at' => 'datetime',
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

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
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

    /*
    |--------------------------------------------------------------------------
    | Métodos
    |--------------------------------------------------------------------------
    */

    public function isOnline(): bool
    {
        return $this->status === self::STATUS_ONLINE;
    }

    public function isWireGuard(): bool
    {
        return $this->type === self::TYPE_WIREGUARD;
    }

    public function markOnline(): void
    {
        $this->update([
            'status' => self::STATUS_ONLINE,
            'last_seen_at' => now(),
        ]);
    }

    public function markOffline(): void
    {
        $this->update([
            'status' => self::STATUS_OFFLINE,
        ]);
    }
}
