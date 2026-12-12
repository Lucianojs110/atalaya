<?php

namespace App\Services\Events;

use App\Models\Camera;
use App\Models\Device;
use App\Models\DeviceEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class EzvizEventService
{
    public function __construct(
        protected DeviceEventIngestionService $ingestionService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Recibir evento EZVIZ
    |--------------------------------------------------------------------------
    */

    public function ingest(array $data): array
    {
        $validated = Validator::make($data, [

            'account_id' => 'required|integer|min:1',

            'serial' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9-]+$/',
            ],

            'channel' => 'required|integer|min:1|max:256',

            'channel_type' => 'nullable|integer',

            'external_event_id' => 'required|string|max:255',

            'alarm_code' => 'required|integer',

            'sub_type' => 'nullable|integer',

            'occurred_at' => 'nullable|date',

            'received_at' => 'nullable|numeric|min:1',

            'device_name' => 'nullable|string|max:255',

        ])->validate();

        /*
        |--------------------------------------------------------------------------
        | Normalizar tipo de evento
        |--------------------------------------------------------------------------
        */

        $type = $this->resolveEventType(
            $validated
        );

        if (! $type) {

            return [
                'success' => true,
                'status' => 'ignored',
                'reason' => 'unsupported_event_type',
                'alarm_code' => $validated['alarm_code'],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar dispositivo
        |--------------------------------------------------------------------------
        |
        | No incluir dispositivos eliminados mediante SoftDeletes.
        |
        */

        $device = Device::query()
            ->where('brand', Device::BRAND_EZVIZ)
            ->where(
                'cloud_account_id',
                $validated['account_id']
            )
            ->where(
                'serial_number',
                $validated['serial']
            )
            ->where('is_active', true)
            ->whereHas('site', function ($query) {

                $query->where('is_active', true);
            })
            ->first();

        if (! $device) {

            return [
                'success' => true,
                'status' => 'ignored',
                'reason' => 'device_not_found',
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar cámara
        |--------------------------------------------------------------------------
        */

        $camera = Camera::query()
            ->where('device_id', $device->id)
            ->where(
                'channel',
                $validated['channel']
            )
            ->active()
            ->first();

        if (! $camera) {

            return [
                'success' => true,
                'status' => 'ignored',
                'reason' => 'camera_not_found',
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Resolver fecha
        |--------------------------------------------------------------------------
        */

        $occurredAt = $this->resolveEventDate(
            $validated
        );

        /*
        |--------------------------------------------------------------------------
        | Enviar al procesador central
        |--------------------------------------------------------------------------
        |
        | El servicio central registra el evento, controla
        | duplicados y despacha ProcessDeviceEventJob.
        |
        */

        $event = $this->ingestionService->ingest(
            $camera,
            [

                'type' => $type,

                'source' => 'ezviz',

                'external_event_id' =>
                $validated['external_event_id'],

                'severity' =>
                DeviceEvent::SEVERITY_WARNING,

                'title' => 'Detección inteligente',

                'description' =>
                'Detección inteligente recibida desde EZVIZ.',

                'started_at' =>
                $occurredAt->toIso8601String(),

                'ended_at' =>
                $occurredAt->toIso8601String(),

                'payload' => [
                    ...$validated,
                    'provider' => 'ezviz',
                    'transport' => 'channel99',
                ],

            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Resultado
        |--------------------------------------------------------------------------
        */

        return [

            'success' => true,

            'status' => $event->wasRecentlyCreated
                ? 'created'
                : 'duplicate',

            'event_id' => $event->id,

            'device_id' => $device->id,

            'camera_id' => $camera->id,

            'event_type' => $event->type,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar códigos EZVIZ
    |--------------------------------------------------------------------------
    */

    protected function resolveEventType(
        array $data
    ): ?string {

        return match ((int) $data['alarm_code']) {

            10079 => DeviceEvent::TYPE_MOTION,

            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver fecha del evento
    |--------------------------------------------------------------------------
    */

    protected function resolveEventDate(
        array $data
    ): Carbon {

        $timezone = config(
            'app.timezone',
            'UTC'
        );

        if (! empty($data['occurred_at'])) {

            return Carbon::parse(
                $data['occurred_at'],
                config(
                    'services.ezviz.event_timezone',
                    'America/Argentina/Buenos_Aires'
                )
            )->setTimezone($timezone);
        }

        if (! empty($data['received_at'])) {

            return Carbon::createFromTimestamp(
                (float) $data['received_at'],
                $timezone
            );
        }

        return now();
    }
}
