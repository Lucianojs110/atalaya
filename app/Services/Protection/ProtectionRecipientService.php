<?php

namespace App\Services\Protection;

use App\Models\Camera;
use App\Models\CameraProtectionRecipient;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

class ProtectionRecipientService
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
        protected CameraProtectionService $protectionService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Obtener destinatarios
    |--------------------------------------------------------------------------
    */

    public function getRecipients(
        Camera $camera,
        User $actor
    ): Collection {
        $this->authorizeManagement($camera, $actor);

        $settings = $this->protectionService
            ->getSettings($camera);

        if (! $settings) {
            return collect();
        }

        return $settings->recipients()
            ->with('user')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Crear destinatario
    |--------------------------------------------------------------------------
    */

    public function create(
        Camera $camera,
        array $data,
        User $actor
    ): CameraProtectionRecipient {
        $this->authorizeManagement($camera, $actor);

        $data = $this->validateData($camera, $data);

        return DB::transaction(function () use (
            $camera,
            $data
        ) {
            $settings = $this->protectionService
                ->getOrCreateSettings($camera);

            $settings->newQuery()
                ->whereKey($settings->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->validateDuplicate(
                $settings->id,
                $data
            );

            return $settings->recipients()->create($data);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar destinatario
    |--------------------------------------------------------------------------
    */

    public function update(
        Camera $camera,
        int $recipientId,
        array $data,
        User $actor
    ): CameraProtectionRecipient {
        $this->authorizeManagement($camera, $actor);

        return DB::transaction(function () use (
            $camera,
            $recipientId,
            $data
        ) {
            $settings = $this->protectionService
                ->getSettings($camera);

            abort_unless($settings, 404);

            $settings->newQuery()
                ->whereKey($settings->id)
                ->lockForUpdate()
                ->firstOrFail();

            $recipient = $this->findRecipient(
                $camera,
                $recipientId
            );

            $data = $this->validateData(
                $camera,
                array_merge(
                    $recipient->only([
                        'user_id',
                        'name',
                        'channel',
                        'destination',
                        'is_active',
                        'settings',
                    ]),
                    $data
                )
            );

            $this->validateDuplicate(
                $settings->id,
                $data,
                $recipient->id
            );

            $recipient->update($data);

            return $recipient->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar destinatario
    |--------------------------------------------------------------------------
    */

    public function delete(
        Camera $camera,
        int $recipientId,
        User $actor
    ): bool {
        $this->authorizeManagement($camera, $actor);

        return DB::transaction(function () use (
            $camera,
            $recipientId
        ) {
            $recipient = $this->findRecipient(
                $camera,
                $recipientId
            );

            $this->cancelPendingNotifications($recipient);

            return (bool) $recipient->delete();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Activar destinatario
    |--------------------------------------------------------------------------
    */

    public function enable(
        Camera $camera,
        int $recipientId,
        User $actor
    ): CameraProtectionRecipient {
        return $this->update(
            $camera,
            $recipientId,
            ['is_active' => true],
            $actor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar destinatario
    |--------------------------------------------------------------------------
    */

    public function disable(
        Camera $camera,
        int $recipientId,
        User $actor
    ): CameraProtectionRecipient {
        return DB::transaction(function () use (
            $camera,
            $recipientId,
            $actor
        ) {
            $recipient = $this->update(
                $camera,
                $recipientId,
                ['is_active' => false],
                $actor
            );

            $this->cancelPendingNotifications($recipient);

            return $recipient;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Buscar destinatario perteneciente a la cámara
    |--------------------------------------------------------------------------
    */

    protected function findRecipient(
        Camera $camera,
        int $recipientId
    ): CameraProtectionRecipient {
        $settings = $this->protectionService
            ->getSettings($camera);

        abort_unless($settings, 404);

        return $settings->recipients()
            ->whereKey($recipientId)
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Validar configuración
    |--------------------------------------------------------------------------
    */

    protected function validateData(
        Camera $camera,
        array $data
    ): array {
        $data['destination'] = filled(
            $data['destination'] ?? null
        )
            ? trim((string) $data['destination'])
            : null;

        $data['is_active'] ??= true;

        $validated = Validator::make($data, [

            'user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],

            'name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'channel' => [
                'required',
                Rule::in($this->getAvailableChannels()),
            ],

            'destination' => [
                'nullable',
                'string',
                'max:500',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'settings' => [
                'nullable',
                'array',
            ],

        ])->validate();

        $validated['user_id'] ??= null;
        $validated['name'] ??= null;
        $validated['destination'] ??= null;
        $validated['settings'] ??= null;

        $user = null;

        if ($validated['user_id']) {

            $user = User::query()
                ->find($validated['user_id']);

            if (
                ! $user
                || ! $camera->canBeAccessedBy($user)
            ) {
                throw ValidationException::withMessages([
                    'user_id' =>
                    'El usuario no tiene acceso a esta cámara.',
                ]);
            }
        }

        $channel = $validated['channel'];

        $destination = $validated['destination'];

        /*
        |--------------------------------------------------------------------------
        | WhatsApp
        |--------------------------------------------------------------------------
        */

        if ($channel === self::CHANNEL_WHATSAPP) {

            $destination = preg_replace(
                '/[\s().-]+/',
                '',
                (string) $destination
            );

            if (
                ! preg_match(
                    '/^\+?[1-9][0-9]{7,14}$/',
                    $destination
                )
            ) {
                throw ValidationException::withMessages([
                    'destination' =>
                    'Ingresá un número con código de país válido.',
                ]);
            }

            $validated['destination'] = ltrim(
                $destination,
                '+'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Correo electrónico
        |--------------------------------------------------------------------------
        */

        if ($channel === self::CHANNEL_EMAIL) {

            $destination = $destination ?: $user?->email;

            if (
                ! $destination
                || ! filter_var(
                    $destination,
                    FILTER_VALIDATE_EMAIL
                )
            ) {
                throw ValidationException::withMessages([
                    'destination' =>
                    'Ingresá un correo electrónico válido.',
                ]);
            }

            $validated['destination'] = $destination;
        }

        /*
        |--------------------------------------------------------------------------
        | Notificaciones internas y push
        |--------------------------------------------------------------------------
        */

        if (
            in_array($channel, [
                self::CHANNEL_DATABASE,
                self::CHANNEL_PUSH,
            ], true)
        ) {
            if (! $user) {
                throw ValidationException::withMessages([
                    'user_id' =>
                    'Seleccioná un usuario de Atalaya.',
                ]);
            }

            $validated['destination'] = null;
        }

        /*
        |--------------------------------------------------------------------------
        | Webhook
        |--------------------------------------------------------------------------
        */

        if ($channel === self::CHANNEL_WEBHOOK) {

            if (
                ! $destination
                || ! filter_var(
                    $destination,
                    FILTER_VALIDATE_URL
                )
                || strtolower(
                    (string) parse_url(
                        $destination,
                        PHP_URL_SCHEME
                    )
                ) !== 'https'
            ) {
                throw ValidationException::withMessages([
                    'destination' =>
                    'Ingresá una URL HTTPS válida.',
                ]);
            }
        }

        return $validated;
    }

    /*
    |--------------------------------------------------------------------------
    | Evitar destinatarios duplicados
    |--------------------------------------------------------------------------
    */

    protected function validateDuplicate(
        int $settingId,
        array $data,
        ?int $ignoreId = null
    ): void {
        $query = CameraProtectionRecipient::query()
            ->where(
                'camera_protection_setting_id',
                $settingId
            )
            ->where('channel', $data['channel']);

        if (
            in_array($data['channel'], [
                self::CHANNEL_DATABASE,
                self::CHANNEL_PUSH,
            ], true)
        ) {
            $query->where(
                'user_id',
                $data['user_id']
            );
        } else {
            $query->where(
                'destination',
                $data['destination']
            );
        }

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'destination' =>
                'Este destinatario ya está configurado.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar notificaciones pendientes
    |--------------------------------------------------------------------------
    */

    protected function cancelPendingNotifications(
        CameraProtectionRecipient $recipient
    ): int {
        return DB::table('device_event_notifications')
            ->where(
                'camera_protection_recipient_id',
                $recipient->id
            )
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'next_attempt_at' => null,
                'last_error' =>
                'Destinatario eliminado o desactivado.',
                'updated_at' => now(),
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar permisos
    |--------------------------------------------------------------------------
    */

    protected function authorizeManagement(
        Camera $camera,
        User $actor
    ): void {
        $current = Camera::query()
            ->whereKey($camera->id)
            ->first();

        $device = $current?->device;
        $site = $device?->site;

        if (
            ! $current
            || $current->trashed()
            || ! $device
            || $device->trashed()
            || ! $site
            || $site->trashed()
        ) {
            throw new AuthorizationException(
                'La cámara no está disponible.'
            );
        }

        if ($actor->isSuperAdmin()) {
            return;
        }

        if (
            $site->is_active
            && $site->isOwnedBy($actor)
        ) {
            return;
        }

        throw new AuthorizationException(
            'No tenés permisos para configurar esta cámara.'
        );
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
