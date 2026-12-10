<?php

namespace App\Services\Protection;

use App\Models\Camera;
use App\Models\DeviceEvent;
use App\Models\DeviceEventNotification;
use App\Models\CameraProtectionRecipient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ProtectionNotificationService
{
    /*
    |--------------------------------------------------------------------------
    | Canales disponibles
    |--------------------------------------------------------------------------
    */

    public const CHANNEL_WHATSAPP = 'whatsapp';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_DATABASE = 'database';
    public const CHANNEL_PUSH = 'push';
    public const CHANNEL_WEBHOOK = 'webhook';

    /*
    |--------------------------------------------------------------------------
    | Dependencias
    |--------------------------------------------------------------------------
    */

    public function __construct(
        protected CameraProtectionService $protectionService,
        protected ProtectionEventProcessor $eventProcessor
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Generar notificaciones de un evento
    |--------------------------------------------------------------------------
    */

    public function createForEvent(
        DeviceEvent $event,
        ?string $snapshotPath = null
    ): Collection {
        if (! $event->exists) {
            return collect();
        }

        $lock = Cache::lock(
            "atalaya:protection:notifications:event:{$event->id}",
            60
        );

        return $lock->block(5, function () use (
            $event,
            $snapshotPath
        ) {
            return $this->prepareNotifications(
                $event,
                $snapshotPath
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar notificaciones
    |--------------------------------------------------------------------------
    */

    protected function prepareNotifications(
        DeviceEvent $event,
        ?string $snapshotPath
    ): Collection {
        $event = $event->fresh();

        if (! $event) {
            return collect();
        }

        if (! $this->protectionService->shouldNotify($event)) {
            return collect();
        }

        $camera = $event->camera()->first();

        if (! $camera) {
            return collect();
        }

        /*
        |--------------------------------------------------------------------------
        | Evitar procesar nuevamente el mismo evento
        |--------------------------------------------------------------------------
        */

        $existing = DeviceEventNotification::query()
            ->where('device_event_id', $event->id)
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        /*
        |--------------------------------------------------------------------------
        | Obtener destinatarios válidos
        |--------------------------------------------------------------------------
        */

        $recipients = $this->protectionService
            ->getRecipients($camera)
            ->filter(
                fn(CameraProtectionRecipient $recipient) =>
                $this->isValidRecipient(
                    $recipient,
                    $camera
                )
            )
            ->values();

        if ($recipients->isEmpty()) {
            return collect();
        }

        /*
        |--------------------------------------------------------------------------
        | Configuración de protección
        |--------------------------------------------------------------------------
        */

        $settings = $this->protectionService
            ->getSettings($camera);

        if (! $settings) {
            return collect();
        }

        if (! $settings->include_snapshot) {
            $snapshotPath = null;
        }

        /*
        |--------------------------------------------------------------------------
        | Reservar intervalo de notificación
        |--------------------------------------------------------------------------
        */

        $allowed = $this->eventProcessor->acquireAction(
            $event,
            ProtectionCooldownService::ACTION_NOTIFICATION
        );

        if (! $allowed) {
            return collect();
        }

        /*
        |--------------------------------------------------------------------------
        | Generar notificaciones
        |--------------------------------------------------------------------------
        */

        return DB::transaction(function () use (
            $event,
            $camera,
            $recipients,
            $snapshotPath
        ) {
            $notifications = collect();

            foreach ($recipients as $recipient) {

                $notification = $this->createNotification(
                    $event,
                    $camera,
                    $recipient,
                    $snapshotPath
                );

                $notifications->push($notification);
            }

            return $notifications;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Crear notificación individual
    |--------------------------------------------------------------------------
    */

    protected function createNotification(
        DeviceEvent $event,
        Camera $camera,
        CameraProtectionRecipient $recipient,
        ?string $snapshotPath
    ): DeviceEventNotification {
        return DeviceEventNotification::query()
            ->firstOrCreate(
                [
                    'device_event_id' => $event->id,

                    'camera_protection_recipient_id' =>
                    $recipient->id,
                ],
                [
                    'uuid' => (string) Str::uuid(),

                    'user_id' => $recipient->user_id,

                    'channel' => $recipient->channel,

                    'destination' =>
                    $this->resolveDestination($recipient),

                    'subject' =>
                    $this->buildSubject($event, $camera),

                    'message' =>
                    $this->buildMessage($event, $camera),

                    'snapshot_path' => $snapshotPath,

                    'status' => 'pending',

                    'attempts' => 0,

                    'next_attempt_at' => now(),

                    'metadata' => [
                        'camera_id' => $camera->id,

                        'camera_name' => $camera->name,

                        'device_id' => $event->device_id,

                        'event_type' => $event->type,

                        'source' => 'protection',
                    ],
                ]
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Validar destinatario
    |--------------------------------------------------------------------------
    */

    public function isValidRecipient(
        CameraProtectionRecipient $recipient,
        Camera $camera
    ): bool {
        if (! $recipient->is_active) {
            return false;
        }

        if (
            ! in_array(
                $recipient->channel,
                $this->getAvailableChannels(),
                true
            )
        ) {
            return false;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar usuario asociado
        |--------------------------------------------------------------------------
        */

        if ($recipient->user_id) {

            $user = $recipient->user()->first();

            if (! $user) {
                return false;
            }

            $device = $camera->device()->first();

            $site = $device?->site()->first();

            if (
                ! $site
                || ! $site->canBeAccessedBy($user)
            ) {
                return false;
            }
        }

        $destination = $this->resolveDestination(
            $recipient
        );

        return match ($recipient->channel) {

            self::CHANNEL_WHATSAPP =>
            $destination !== null
                && preg_match(
                    '/^\+?[1-9][0-9]{7,14}$/',
                    $destination
                ) === 1,

            self::CHANNEL_EMAIL =>
            $destination !== null
                && filter_var(
                    $destination,
                    FILTER_VALIDATE_EMAIL
                ) !== false,

            self::CHANNEL_DATABASE,
            self::CHANNEL_PUSH =>
            $recipient->user_id !== null,

            self::CHANNEL_WEBHOOK =>
            $destination !== null
                && filter_var(
                    $destination,
                    FILTER_VALIDATE_URL
                ) !== false
                && strtolower(
                    (string) parse_url(
                        $destination,
                        PHP_URL_SCHEME
                    )
                ) === 'https',

            default => false,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver destino
    |--------------------------------------------------------------------------
    */

    public function resolveDestination(
        CameraProtectionRecipient $recipient
    ): ?string {
        $destination = trim(
            (string) $recipient->destination
        );

        if (
            $destination === ''
            && $recipient->channel === self::CHANNEL_EMAIL
            && $recipient->user_id
        ) {
            $destination = trim(
                (string) $recipient->user?->email
            );
        }

        if ($destination === '') {
            return null;
        }

        if ($recipient->channel === self::CHANNEL_WHATSAPP) {
            return preg_replace(
                '/[\s().-]+/',
                '',
                $destination
            );
        }

        return $destination;
    }

    /*
    |--------------------------------------------------------------------------
    | Generar asunto
    |--------------------------------------------------------------------------
    */

    protected function buildSubject(
        DeviceEvent $event,
        Camera $camera
    ): string {
        $label = $this->getEventLabel($event->type);

        return "Atalaya - {$label} - {$camera->name}";
    }

    /*
    |--------------------------------------------------------------------------
    | Generar mensaje
    |--------------------------------------------------------------------------
    */

    protected function buildMessage(
        DeviceEvent $event,
        Camera $camera
    ): string {
        $device = $camera->device()->first();

        $site = $device?->site()->first();

        $timezone = $site?->timezone
            ?: config('app.timezone', 'UTC');

        $date = ($event->started_at ?? now())
            ->copy()
            ->setTimezone($timezone)
            ->format('d/m/Y H:i:s');

        $eventLabel = $this->getEventLabel(
            $event->type
        );

        $lines = [
            'ATALAYA - Alerta de protección',
            '',
            'Evento: ' . $eventLabel,
            'Instalación: ' . ($site?->name ?? 'Sin instalación'),
            'Cámara: ' . $camera->name,
            'Fecha: ' . $date,
            '',
            'Ingresá a Atalaya para consultar el evento.',
        ];

        return implode("\n", $lines);
    }

    /*
    |--------------------------------------------------------------------------
    | Etiquetas de eventos
    |--------------------------------------------------------------------------
    */

    public function getEventLabel(
        string $eventType
    ): string {
        return match ($eventType) {

            DeviceEvent::TYPE_MOTION =>
            'Movimiento detectado',

            DeviceEvent::TYPE_PERSON =>
            'Persona detectada',

            DeviceEvent::TYPE_VEHICLE =>
            'Vehículo detectado',

            'animal' =>
            'Animal detectado',

            'tamper' =>
            'Manipulación de cámara',

            'offline' =>
            'Pérdida de conexión',

            'online' =>
            'Conexión restablecida',

            default =>
            ucfirst(
                str_replace(
                    ['_', '-'],
                    ' ',
                    $eventType
                )
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener notificaciones pendientes
    |--------------------------------------------------------------------------
    */

    public function getPending(
        int $limit = 100
    ): Collection {
        return DeviceEventNotification::query()
            ->where('status', 'pending')
            ->where(function ($query) {
                $query
                    ->whereNull('next_attempt_at')
                    ->orWhere(
                        'next_attempt_at',
                        '<=',
                        now()
                    );
            })
            ->orderBy('id')
            ->limit(max(1, min($limit, 500)))
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Revalidar antes de enviar
    |--------------------------------------------------------------------------
    */

    public function canSend(
        DeviceEventNotification $notification
    ): bool {
        $notification = $notification->fresh();

        if (! $notification) {
            return false;
        }

        if (
            ! in_array(
                $notification->status,
                ['pending', 'processing'],
                true
            )
        ) {
            return false;
        }

        $event = DeviceEvent::query()
            ->find($notification->device_event_id);

        if (
            ! $event
            || ! $this->protectionService->shouldNotify($event)
        ) {
            return false;
        }

        $camera = $event->camera()->first();

        if (! $camera) {
            return false;
        }

        $recipient = CameraProtectionRecipient::query()
            ->find(
                $notification->camera_protection_recipient_id
            );

        if (! $recipient) {
            return false;
        }

        $settings = $this->protectionService
            ->getSettings($camera);

        if (
            ! $settings
            || (int) $recipient->camera_protection_setting_id
            !== (int) $settings->id
        ) {
            return false;
        }

        if (! $this->isValidRecipient($recipient, $camera)) {
            return false;
        }

        if (
            $notification->channel !== $recipient->channel
            || $notification->destination
            !== $this->resolveDestination($recipient)
            || (int) $notification->user_id
            !== (int) $recipient->user_id
        ) {
            return false;
        }

        if (
            $notification->snapshot_path
            && ! $settings->include_snapshot
        ) {
            return false;
        }

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar notificaciones pendientes de una cámara
    |--------------------------------------------------------------------------
    */

    public function cancelPendingForCamera(
        Camera $camera
    ): int {
        return DeviceEventNotification::query()
            ->where('status', 'pending')
            ->whereIn(
                'device_event_id',
                DeviceEvent::query()
                    ->where('camera_id', $camera->id)
                    ->select('id')
            )
            ->update([
                'status' => 'cancelled',

                'next_attempt_at' => null,

                'last_error' =>
                'Protección de la cámara desactivada.',

                'updated_at' => now(),
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Canales disponibles
    |--------------------------------------------------------------------------
    */

    public function getAvailableChannels(): array
    {
        return [
            self::CHANNEL_WHATSAPP,
            self::CHANNEL_EMAIL,
            self::CHANNEL_DATABASE,
            self::CHANNEL_PUSH,
            self::CHANNEL_WEBHOOK,
        ];
    }

    public function getChannelLabels(): array
    {
        return [
            self::CHANNEL_WHATSAPP => 'WhatsApp',

            self::CHANNEL_EMAIL => 'Correo electrónico',

            self::CHANNEL_DATABASE => 'Notificación interna',

            self::CHANNEL_PUSH => 'Notificación push',

            self::CHANNEL_WEBHOOK => 'Webhook',
        ];
    }
}
