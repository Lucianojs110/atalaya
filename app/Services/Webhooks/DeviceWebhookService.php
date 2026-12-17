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

                    $token = $this->generateToken($device);

                    $webhook->fill([
                        'token' => $token,
                        'token_hash' => $this->hashToken($token),
                        'is_active' => true,
                    ]);

                    $webhook->restore();
                }

                return $webhook;
            }

            $token = $this->generateToken($device);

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

    protected function generateToken(Device $device): string
    {
        do {

            $token = $device->brand === Device::BRAND_DAHUA
                ? $this->generateDahuaToken()
                : Str::random(8);

            $exists = DeviceWebhook::withTrashed()
                ->where('token_hash', $this->hashToken($token))
                ->exists();
        } while ($exists);

        return $token;
    }

    protected function generateDahuaToken(): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz0123456789';

        $token = '';

        for ($i = 0; $i < 8; $i++) {
            $token .= $characters[random_int(0, strlen($characters) - 1)];
        }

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

            $token = $this->generateToken($device);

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
    | Identificar dispositivo Dahua mediante subdominio
    |--------------------------------------------------------------------------
    */

    public function resolveFromHost(string $host): ?DeviceWebhook
    {
        $host = strtolower(rtrim($host, '.'));

        $domain = preg_quote($this->getDahuaDomain(), '/');

        if (! preg_match(
            '/^dh-([a-z0-9]{8})\.' . $domain . '$/D',
            $host,
            $matches
        )) {
            return null;
        }

        $webhook = $this->resolve($matches[1]);

        if (! $webhook) {
            return null;
        }

        if ($webhook->device?->brand !== Device::BRAND_DAHUA) {
            return null;
        }

        return $webhook;
    }

    /*
    |--------------------------------------------------------------------------
    | Dominio para dispositivos Dahua
    |--------------------------------------------------------------------------
    */

    protected function getDahuaDomain(): string
    {
        return 'lajugada.online';
    }

    public function getDahuaHost(DeviceWebhook $webhook): string
    {
        if (! preg_match(
            '/^[a-z0-9]{8}$/D',
            $webhook->token
        )) {
            throw new InvalidArgumentException(
                'El token Dahua debe regenerarse para utilizar subdominios.'
            );
        }

        return 'dh-'
            . $webhook->token
            . '.'
            . $this->getDahuaDomain();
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

        $configuration = [
            'url' => $url,
            'host' => $parts['host'],
            'path' => $parts['path'],
            'protocol' => strtoupper($scheme),
            'port' => $parts['port']
                ?? ($scheme === 'https' ? 443 : 80),
        ];

        if ($webhook->device?->brand === Device::BRAND_DAHUA) {

            $validToken = preg_match(
                '/^[a-z0-9]{8}$/D',
                $webhook->token
            ) === 1;

            $configuration['requires_token_regeneration'] = ! $validToken;

            $configuration['notification_path'] = '/cgi-bin/NotifyEvent';

            $configuration['image_upload_path'] = $this->getPath($webhook);

            if ($validToken) {

                $host = $this->getDahuaHost($webhook);

                $configuration['host'] = $host;

                $configuration['url'] = $scheme
                    . '://'
                    . $host
                    . '/cgi-bin/NotifyEvent';

                $configuration['protocol'] = strtoupper($scheme);

                $configuration['port'] = $scheme === 'https'
                    ? 443
                    : 80;
            }
        }

        return $configuration;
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
