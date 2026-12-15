<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceWebhook extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'device_id',
        'token',
        'token_hash',
        'is_active',

        // Recepción
        'last_received_at',
        'last_success_at',
        'last_error_at',
        'last_ip',
        'last_error',

        // Estadísticas
        'received_count',
        'processed_count',
        'failed_count',
    ];

    protected $hidden = [
        'token',
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'is_active' => 'boolean',

            'last_received_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_error_at' => 'datetime',

            'received_count' => 'integer',
            'processed_count' => 'integer',
            'failed_count' => 'integer',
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForDevice(
        Builder $query,
        int $deviceId
    ): Builder {
        return $query->where('device_id', $deviceId);
    }

    public function scopeForToken(
        Builder $query,
        string $token
    ): Builder {
        return $query->where(
            'token_hash',
            hash('sha256', $token)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Estado
    |--------------------------------------------------------------------------
    */

    public function isEnabled(): bool
    {
        return ! $this->trashed()
            && $this->is_active
            && $this->device?->is_active === true
            && $this->device?->site?->is_active === true;
    }

    public function enable(): void
    {
        $this->update([
            'is_active' => true,
        ]);
    }

    public function disable(): void
    {
        $this->update([
            'is_active' => false,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Recepción de eventos
    |--------------------------------------------------------------------------
    */

    public function markReceived(?string $ip = null): void
    {
        $this->increment('received_count', 1, [
            'last_received_at' => now(),
            'last_ip' => $ip,
        ]);
    }

    public function markProcessed(): void
    {
        $this->increment('processed_count', 1, [
            'last_success_at' => now(),
        ]);
    }

    public function markFailed(string $error): void
    {
        $this->increment('failed_count', 1, [
            'last_error_at' => now(),
            'last_error' => $error,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Etiquetas
    |--------------------------------------------------------------------------
    */

    public function getStatusLabelAttribute(): string
    {
        if (! $this->isEnabled()) {
            return 'Deshabilitado';
        }

        if (! $this->last_received_at) {
            return 'Esperando eventos';
        }

        if (
            $this->last_error_at
            && (
                ! $this->last_success_at
                || $this->last_error_at->gte(
                    $this->last_success_at
                )
            )
        ) {
            return 'Error de procesamiento';
        }

        return 'Activo';
    }
}
