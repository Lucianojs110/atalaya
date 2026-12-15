<?php

namespace App\Services\Events;

use App\Models\Camera;
use App\Models\Device;
use App\Models\DeviceEvent;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use SimpleXMLElement;

class HikvisionEventService
{
    public function __construct(
        protected DeviceEventIngestionService $ingestionService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Recibir evento Hikvision
    |--------------------------------------------------------------------------
    */

    public function ingest(
        Device $device,
        string $xml
    ): array {

        if (! $device->isHikvision()) {

            return $this->ignored('invalid_device_brand');
        }

        if (
            ! $device->is_active
            || ! $device->site?->is_active
            || $device->trashed()
        ) {

            return $this->ignored('device_not_available');
        }

        /*
        |--------------------------------------------------------------------------
        | Interpretar XML
        |--------------------------------------------------------------------------
        */

        $data = $this->parseXml($xml);

        /*
        |--------------------------------------------------------------------------
        | Normalizar tipo de evento
        |--------------------------------------------------------------------------
        */

        $type = $this->resolveEventType(
            $data['event_type']
        );

        if (! $type) {

            return $this->ignored(
                'unsupported_event_type',
                [
                    'event_type' => $data['event_type'],
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Procesar únicamente activaciones
        |--------------------------------------------------------------------------
        */

        if ($data['event_state'] !== 'active') {

            return $this->ignored(
                'inactive_event',
                [
                    'event_type' => $data['event_type'],
                    'event_state' => $data['event_state'],
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Evitar notificaciones repetidas
        |--------------------------------------------------------------------------
        */

        if ($data['active_post_count'] > 1) {

            return $this->ignored(
                'repeated_notification'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar cámara
        |--------------------------------------------------------------------------
        */

        $camera = Camera::query()
            ->where('device_id', $device->id)
            ->where('channel', $data['channel'])
            ->active()
            ->first();

        if (! $camera) {

            return $this->ignored(
                'camera_not_found',
                [
                    'device_id' => $device->id,
                    'channel' => $data['channel'],
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Resolver fecha
        |--------------------------------------------------------------------------
        */

        $occurredAt = $this->resolveEventDate(
            $data['date_time']
        );

        /*
        |--------------------------------------------------------------------------
        | Identificador externo
        |--------------------------------------------------------------------------
        */

        $externalId = $this->resolveExternalId(
            $device,
            $data,
            $occurredAt
        );

        /*
        |--------------------------------------------------------------------------
        | Enviar al procesador central
        |--------------------------------------------------------------------------
        */

        $event = $this->ingestionService->ingest(
            $camera,
            [
                'type' => $type,

                'source' => 'hikvision',

                'external_event_id' => $externalId,

                'description' =>
                'Evento recibido desde Hikvision mediante HTTP.',

                'started_at' =>
                $occurredAt->toIso8601String(),

                'ended_at' =>
                $occurredAt->toIso8601String(),

                'payload' => [
                    ...$data,
                    'provider' => 'hikvision',
                    'transport' => 'http_webhook',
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
    | Interpretar XML de Hikvision
    |--------------------------------------------------------------------------
    */

    protected function parseXml(string $xml): array
    {
        $xml = trim($xml);

        if ($xml === '') {

            throw new InvalidArgumentException(
                'El contenido XML está vacío.'
            );
        }

        if (strlen($xml) > 1048576) {

            throw new InvalidArgumentException(
                'El contenido XML supera el tamaño permitido.'
            );
        }

        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {

            throw new InvalidArgumentException(
                'El XML contiene declaraciones no permitidas.'
            );
        }

        $previous = libxml_use_internal_errors(true);

        try {

            $document = simplexml_load_string(
                $xml,
                SimpleXMLElement::class,
                LIBXML_NONET
            );

            if ($document === false) {

                throw new InvalidArgumentException(
                    'El contenido XML de Hikvision no es válido.'
                );
            }

            if (
                $document->getName()
                !== 'EventNotificationAlert'
            ) {

                throw new InvalidArgumentException(
                    'El XML no corresponde a un evento Hikvision.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Extraer campos independientemente del namespace
            |--------------------------------------------------------------------------
            */

            $channel = $this->xmlValue(
                $document,
                'dynChannelID'
            );

            if ($channel === null || $channel === '') {

                $channel = $this->xmlValue(
                    $document,
                    'channelID'
                );
            }

            $eventType = $this->xmlValue(
                $document,
                'eventType'
            );

            $eventState = $this->xmlValue(
                $document,
                'eventState'
            );

            $dateTime = $this->xmlValue(
                $document,
                'dateTime'
            );

            $activePostCount = $this->xmlValue(
                $document,
                'activePostCount'
            );

            if (! filled($eventType)) {

                throw new InvalidArgumentException(
                    'El evento no contiene eventType.'
                );
            }

            if (! filled($eventState)) {

                throw new InvalidArgumentException(
                    'El evento no contiene eventState.'
                );
            }

            return [
                'channel' => (int) $channel,

                'channel_id' => $this->xmlValue(
                    $document,
                    'channelID'
                ),

                'dynamic_channel_id' => $this->xmlValue(
                    $document,
                    'dynChannelID'
                ),

                'event_type' => strtolower(
                    trim($eventType)
                ),

                'event_state' => strtolower(
                    trim($eventState)
                ),

                'date_time' => $dateTime,

                'active_post_count' =>
                (int) ($activePostCount ?? 1),

                'event_description' => $this->xmlValue(
                    $document,
                    'eventDescription'
                ),

                'channel_name' => $this->xmlValue(
                    $document,
                    'channelName'
                ),

                'ip_address' => $this->xmlValue(
                    $document,
                    'ipAddress'
                ),

                'mac_address' => $this->xmlValue(
                    $document,
                    'macAddress'
                ),

                'event_id' => $this->xmlValue(
                    $document,
                    'eventID'
                ),
            ];
        } finally {

            libxml_clear_errors();

            libxml_use_internal_errors($previous);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener valor XML
    |--------------------------------------------------------------------------
    */

    protected function xmlValue(
        SimpleXMLElement $document,
        string $field
    ): ?string {

        $nodes = $document->xpath(
            './*[local-name()="' . $field . '"]'
        );

        if (! $nodes || ! isset($nodes[0])) {

            return null;
        }

        $value = trim((string) $nodes[0]);

        return $value !== ''
            ? $value
            : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar tipos de eventos
    |--------------------------------------------------------------------------
    */

    protected function resolveEventType(
        string $eventType
    ): ?string {

        return match (strtolower($eventType)) {

            'vmd' =>
            DeviceEvent::TYPE_MOTION,

            'linedetection' =>
            DeviceEvent::TYPE_LINE_CROSSING,

            'fielddetection' =>
            DeviceEvent::TYPE_INTRUSION,

            'shelteralarm',
            'tampering' =>
            DeviceEvent::TYPE_TAMPERING,

            'videoloss' =>
            DeviceEvent::TYPE_VIDEO_LOSS,

            'alarminput',
            'io' =>
            DeviceEvent::TYPE_ALARM_INPUT,

            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver fecha del evento
    |--------------------------------------------------------------------------
    */

    protected function resolveEventDate(
        ?string $dateTime
    ): Carbon {

        if (! filled($dateTime)) {

            throw new InvalidArgumentException(
                'El evento no contiene dateTime.'
            );
        }

        return Carbon::parse(
            $dateTime,
            config('app.timezone', 'UTC')
        )->setTimezone(
            config('app.timezone', 'UTC')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Generar identificador externo
    |--------------------------------------------------------------------------
    */

    protected function resolveExternalId(
        Device $device,
        array $data,
        Carbon $occurredAt
    ): string {

        $identity = [
            $device->id,
            $data['channel'],
            $data['event_type'],
            $data['event_id'] ?? '',
            $occurredAt->copy()->utc()->format(
                'Y-m-d\TH:i:s.u\Z'
            ),
        ];

        return 'hikvision-' . hash(
            'sha256',
            implode('|', $identity)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Evento ignorado
    |--------------------------------------------------------------------------
    */

    protected function ignored(
        string $reason,
        array $data = []
    ): array {

        return [
            'success' => true,
            'status' => 'ignored',
            'reason' => $reason,
            ...$data,
        ];
    }
}
