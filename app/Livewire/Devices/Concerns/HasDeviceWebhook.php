<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\Device;
use App\Services\Webhooks\DeviceWebhookService;
use Livewire\Attributes\Computed;

trait HasDeviceWebhook
{
    /*
    |--------------------------------------------------------------------------
    | Obtener dispositivo autorizado
    |--------------------------------------------------------------------------
    */

    protected function getWebhookDevice(): Device
    {
        abort_unless($this->deviceId, 404);

        $device = $this->getSite()
            ->devices()
            ->findOrFail($this->deviceId);

        $this->authorize('update', $device);

        return $device;
    }

    /*
    |--------------------------------------------------------------------------
    | Configuración del webhook
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function deviceWebhook(): ?array
    {
        if (! $this->deviceId) {
            return null;
        }

        $device = $this->getWebhookDevice();

        $webhook = $device->webhook()->first();

        if (! $webhook) {
            return null;
        }

        $configuration = app(DeviceWebhookService::class)
            ->getConfiguration($webhook);

        return array_merge($configuration, [
            'id' => $webhook->id,

            'is_active' => $webhook->is_active,
            'is_enabled' => $webhook->isEnabled(),

            'status_label' => $webhook->status_label,

            'last_received_at' => $webhook
                ->last_received_at?->format('d/m/Y H:i:s'),

            'last_success_at' => $webhook
                ->last_success_at?->format('d/m/Y H:i:s'),

            'last_error_at' => $webhook
                ->last_error_at?->format('d/m/Y H:i:s'),

            'last_ip' => $webhook->last_ip,
            'last_error' => $webhook->last_error,

            'received_count' => $webhook->received_count,
            'processed_count' => $webhook->processed_count,
            'failed_count' => $webhook->failed_count,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Generar webhook
    |--------------------------------------------------------------------------
    */

    public function generateDeviceWebhook(): void
    {
        $device = $this->getWebhookDevice();

        app(DeviceWebhookService::class)
            ->getOrCreate($device);

        unset($this->deviceWebhook);

        session()->flash(
            'webhook-success',
            'Webhook generado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Habilitar webhook
    |--------------------------------------------------------------------------
    */

    public function enableDeviceWebhook(): void
    {
        $device = $this->getWebhookDevice();

        app(DeviceWebhookService::class)
            ->enable($device);

        unset($this->deviceWebhook);

        session()->flash(
            'webhook-success',
            'Webhook habilitado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Deshabilitar webhook
    |--------------------------------------------------------------------------
    */

    public function disableDeviceWebhook(): void
    {
        $device = $this->getWebhookDevice();

        app(DeviceWebhookService::class)
            ->disable($device);

        unset($this->deviceWebhook);

        session()->flash(
            'webhook-success',
            'Webhook deshabilitado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Regenerar token
    |--------------------------------------------------------------------------
    */

    public function regenerateDeviceWebhook(): void
    {
        $device = $this->getWebhookDevice();

        app(DeviceWebhookService::class)
            ->regenerateToken($device);

        unset($this->deviceWebhook);

        session()->flash(
            'webhook-success',
            'Token regenerado. Actualizá la URL en el dispositivo.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar estado
    |--------------------------------------------------------------------------
    */

    public function refreshDeviceWebhook(): void
    {
        $this->getWebhookDevice();

        unset($this->deviceWebhook);
    }
}
