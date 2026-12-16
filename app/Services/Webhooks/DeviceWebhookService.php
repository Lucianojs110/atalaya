<?php

namespace App\Services\Webhooks;

use App\Models\Device;
use App\Models\DeviceWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DeviceWebhookService
{
    /*
    |--------------------------------------------------------------------------
    | Crear o recuperar webhook
    |--------------------------------------------------------------------------
    */

    public function getOrCreate(Device $device): DeviceWebhook
    {
        return DB::transaction(function () use ($device) {

            $device = Device::query()
                ->lockForUpdate()
                ->findOrFail($device->id);

            $webhook = DeviceWebhook::withTrashed()
                ->where('device_id', $device->id)
                ->first();

            if ($webhook) {

                if ($webhook->trashed()) {

                    $token = $this->generateToken();

                    $webhook->fill([
                        'token' => $token,
                        'token_hash' => $this->hashToken($token),
                        'is_active' => true,
                    ]);

                    $webhook->restore();
                }

                return $webhook;
            }

            $token = $this->generateToken();

            return DeviceWebhook::create([
                'device_id' => $device->id,
                'token' => $token,
                'token_hash' => $this->hashToken($token),
                'is_active' => true,
            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Generación de tokens
    |--------------------------------------------------------------------------
    */

    protected function generateToken(): string
    {
        do {

            $token = Str::random(8);

            $exists = DeviceWebhook::withTrashed()
                ->where('token_hash', $this->hashToken($token))
                ->exists();
        } while ($exists);

        return $token;
    }

    protected function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /*
    |--------------------------------------------------------------------------
    | Regenerar token
    |--------------------------------------------------------------------------
    */

    public function regenerateToken(Device $device): DeviceWebhook
    {
        return DB::transaction(function () use ($device) {

            $webhook = $this->getOrCreate($device);

            $token = $this->generateToken();

            $webhook->update([
                'token' => $token,
                'token_hash' => $this->hashToken($token),
            ]);

            return $webhook->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Identificar dispositivo mediante token
    |--------------------------------------------------------------------------
    */

    public function resolve(string $token): ?DeviceWebhook
    {
        if (! preg_match(
            '/^(?:[a-zA-Z0-9]{8}|[a-f0-9]{64})$/D',
            $token
        )) {
            return null;
        }

        $webhook = DeviceWebhook::query()
            ->active()
            ->forToken($token)
            ->with('device.site')
            ->first();

        if (! $webhook || ! $webhook->isEnabled()) {
            return null;
        }

        return $webhook;
    }

    /*
    |--------------------------------------------------------------------------
    | Construcción de URL
    |--------------------------------------------------------------------------
    */

    public function getPath(DeviceWebhook $webhook): string
    {
        $token = $webhook->token;

        if (strlen($token) === 64) {
            return '/api/webhooks/' . $token;
        }

        return '/api/w/' . $token;
    }

    public function getUrl(DeviceWebhook $webhook): string
    {
        return rtrim(config('app.url'), '/')
            . $this->getPath($webhook);
    }

    /*
    |--------------------------------------------------------------------------
    | Configuración para dispositivos
    |--------------------------------------------------------------------------
    */

    public function getConfiguration(
        DeviceWebhook $webhook
    ): array {

        $url = $this->getUrl($webhook);

        $parts = parse_url($url);

        if (
            ! $parts
            || empty($parts['host'])
            || ! in_array(
                $parts['scheme'] ?? null,
                ['http', 'https'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'La URL de Atalaya no es válida.'
            );
        }

        $scheme = $parts['scheme'];

        return [
            'url' => $url,
            'host' => $parts['host'],
            'path' => $parts['path'],
            'protocol' => strtoupper($scheme),
            'port' => $parts['port']
                ?? ($scheme === 'https' ? 443 : 80),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Habilitar y deshabilitar
    |--------------------------------------------------------------------------
    */

    public function enable(Device $device): DeviceWebhook
    {
        $webhook = $this->getOrCreate($device);

        $webhook->enable();

        return $webhook->refresh();
    }

    public function disable(Device $device): void
    {
        $device->webhook()->first()?->disable();
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar webhook
    |--------------------------------------------------------------------------
    */

    public function delete(Device $device): void
    {
        DB::transaction(function () use ($device) {

            $device = Device::query()
                ->lockForUpdate()
                ->findOrFail($device->id);

            $webhook = $device->webhook()->first();

            if (! $webhook) {
                return;
            }

            $webhook->disable();

            $webhook->delete();
        });
    }
}
