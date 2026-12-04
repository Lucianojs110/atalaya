<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\CloudAccount;
use App\Models\Device;
use App\Services\P2p\EzvizService;
use App\Services\P2p\EzvizImportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use RuntimeException;
use Throwable;

trait HasEzviz
{
    /*
    |--------------------------------------------------------------------------
    | Propiedades de autenticación
    |--------------------------------------------------------------------------
    */

    #[Locked]
    public string $ezvizAuthStep = 'idle';

    #[Locked]
    public ?string $ezvizTerminalStatus = null;

    #[Locked]
    public ?string $ezvizVerificationType = null;

    #[Locked]
    public ?string $ezvizChallengeId = null;

    #[Locked]
    public ?string $ezvizCaptchaImage = null;

    public string $ezvizCaptchaCode = '';

    public string $ezvizVerificationCode = '';

    /*
    |--------------------------------------------------------------------------
    | Identificar conexión EZVIZ
    |--------------------------------------------------------------------------
    */

    public function isEzviz(): bool
    {
        return $this->brand === Device::BRAND_EZVIZ
            && $this->connectionType === Device::CONNECTION_P2P;
    }

    /*
    |--------------------------------------------------------------------------
    | Autorización
    |--------------------------------------------------------------------------
    */

    protected function authorizeEzviz(): void
    {
        abort_unless($this->isEzviz(), 422);

        $this->authorizeCloud();
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener cuenta EZVIZ
    |--------------------------------------------------------------------------
    */

    protected function getEzvizAccount(): CloudAccount
    {
        $this->authorizeEzviz();

        return $this->getCloudAccount();
    }

    /*
    |--------------------------------------------------------------------------
    | Contexto de autenticación temporal
    |--------------------------------------------------------------------------
    */

    protected function ezvizAuthCacheKey(): string
    {
        return sprintf(
            'ezviz-auth:%d:%d:%s',
            auth()->id(),
            $this->siteId,
            hash('sha256', $this->ezvizChallengeId ?? '')
        );
    }

    protected function getEzvizAuthContext(): array
    {
        if (! $this->ezvizChallengeId) {
            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'No hay una autenticación EZVIZ pendiente.',
            ]);
        }

        $context = Cache::get(
            $this->ezvizAuthCacheKey()
        );

        $accountId = $this->newCloudAccount
            ? null
            : (int) $this->cloudAccountId;

        if (
            ! is_array($context)
            || ($context['account_id'] ?? null) !== $accountId
        ) {
            $this->resetEzvizAuth();

            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'La autenticación expiró. Iniciá sesión nuevamente.',
            ]);
        }

        return $context;
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar autenticación
    |--------------------------------------------------------------------------
    */

    protected function resetEzvizAuth(): void
    {
        if ($this->ezvizChallengeId && $this->siteId) {
            Cache::forget(
                $this->ezvizAuthCacheKey()
            );
        }

        $this->reset([
            'ezvizAuthStep',
            'ezvizTerminalStatus',
            'ezvizVerificationType',
            'ezvizChallengeId',
            'ezvizCaptchaImage',
            'ezvizCaptchaCode',
            'ezvizVerificationCode',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Consultar dispositivos EZVIZ
    |--------------------------------------------------------------------------
    */

    public function loadEzvizDevices(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        $this->resetEzvizAuth();

        $this->resetCloudDevices();

        $this->resetValidation();

        if ($this->newCloudAccount) {
            $this->loginEzviz();

            return;
        }

        $account = $this->getEzvizAccount();

        try {
            $this->cloudDevices = app(
                EzvizImportService::class
            )->listDevices($account);

            // Consultar dispositivos no confirma el estado
            // actual de vinculación del terminal.

            $this->ezvizTerminalStatus = null;

            $this->ezvizAuthStep = 'authenticated';

            if (empty($this->cloudDevices)) {
                $this->addError(
                    'cloudAccountId',
                    'No se encontraron dispositivos en esta cuenta.'
                );
            }
        } catch (Throwable $exception) {
            $this->ezvizAuthStep = 'reauth_required';

            $this->addError(
                'cloudAccountId',
                'No se pudieron consultar los dispositivos EZVIZ. '
                    . 'Podés intentar autenticar nuevamente la cuenta.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar autenticación EZVIZ
    |--------------------------------------------------------------------------
    */

    public function loginEzviz(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        $this->resetEzvizAuth();

        $this->resetCloudDevices();

        $this->resetValidation();

        /*
        |--------------------------------------------------------------------------
        | Nueva cuenta
        |--------------------------------------------------------------------------
        */

        if ($this->newCloudAccount) {
            $this->validate([
                'cloudAccountName' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudUsername' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudPassword' => [
                    'required',
                    'string',
                    'max:255',
                ],
            ]);

            $accountId = null;

            $username = trim($this->cloudUsername);

            $password = $this->cloudPassword;

            $accountName = trim(
                $this->cloudAccountName
            );
        } else {
            /*
            |--------------------------------------------------------------------------
            | Cuenta existente
            |--------------------------------------------------------------------------
            */

            $account = $this->getEzvizAccount();

            $accountId = $account->id;

            $username = $account->username;

            $password = $account->password;

            $accountName = $account->name;
        }

        try {
            $response = app(EzvizService::class)
                ->login(
                    username: $username,
                    password: $password,
                    accountId: $accountId
                );

            $challengeId = $response['challenge_id']
                ?? null;

            if (
                ! is_string($challengeId)
                || ! preg_match(
                    '/^[a-zA-Z0-9_-]{16,128}$/',
                    $challengeId
                )
            ) {
                throw new RuntimeException(
                    'Identificador de autenticación inválido.'
                );
            }

            $this->ezvizChallengeId = $challengeId;

            /*
            |--------------------------------------------------------------------------
            | Guardar contexto temporal cifrado
            |--------------------------------------------------------------------------
            */

            Cache::put(
                $this->ezvizAuthCacheKey(),
                [
                    'account_id' => $accountId,

                    'name' => $accountName,

                    'username' => encrypt($username),

                    'password' => encrypt($password),
                ],
                now()->addMinutes(10)
            );

            $this->cloudPassword = '';

            $this->handleEzvizAuthResponse(
                $response
            );
        } catch (Throwable $exception) {
            $this->cloudPassword = '';

            $this->resetEzvizAuth();

            $this->addError(
                'cloudAccountId',
                'No se pudo iniciar sesión en EZVIZ. '
                    . 'Revisá las credenciales y la disponibilidad del servicio.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Procesar respuesta de autenticación
    |--------------------------------------------------------------------------
    */

    protected function handleEzvizAuthResponse(
        array $response
    ): void {
        $status = $response['status'] ?? null;

        $terminalStatus = $response['terminal_status']
            ?? null;

        $verificationType = $response['verification_type']
            ?? null;

        if (($response['success'] ?? false) !== true) {
            throw new RuntimeException(
                'La autenticación EZVIZ no fue exitosa.'
            );
        }

        if (
            ! $this->ezvizChallengeId
            || ($response['challenge_id'] ?? null)
            !== $this->ezvizChallengeId
        ) {
            throw new RuntimeException(
                'La autenticación devolvió un identificador inesperado.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | CAPTCHA requerido
        |--------------------------------------------------------------------------
        */

        if ($status === 'captcha_required') {
            $image = $response['captcha_image']
                ?? null;

            if (
                ! is_string($image)
                || strlen($image) > 500000
                || ! preg_match(
                    '/^data:image\/(png|jpeg|gif);base64,'
                        . '[a-zA-Z0-9+\/=]+$/',
                    $image
                )
            ) {
                throw new RuntimeException(
                    'Imagen CAPTCHA inválida.'
                );
            }

            $this->ezvizTerminalStatus = null;

            $this->ezvizVerificationType = 'login';

            $this->ezvizCaptchaImage = $image;

            $this->ezvizCaptchaCode = '';

            $this->ezvizVerificationCode = '';

            $this->ezvizAuthStep = 'captcha_required';

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Código de verificación requerido
        |--------------------------------------------------------------------------
        */

        if ($status === 'verification_required') {
            if ($verificationType === 'terminal_bind') {
                if ($terminalStatus !== 'Login') {
                    throw new RuntimeException(
                        'Estado de vinculación EZVIZ inválido.'
                    );
                }
            } elseif (
                $verificationType !== 'login'
                || $terminalStatus !== null
            ) {
                throw new RuntimeException(
                    'Tipo de verificación EZVIZ inválido.'
                );
            }

            $this->ezvizTerminalStatus = $terminalStatus;

            $this->ezvizVerificationType = $verificationType;

            $this->ezvizCaptchaImage = null;

            $this->ezvizCaptchaCode = '';

            $this->ezvizVerificationCode = '';

            $this->ezvizAuthStep = 'verification_required';

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Autenticación completada
        |--------------------------------------------------------------------------
        */

        if ($status === 'authenticated') {
            if ($terminalStatus !== 'Bind') {
                throw new RuntimeException(
                    'El terminal EZVIZ todavía no está vinculado.'
                );
            }

            $this->ezvizTerminalStatus = 'Bind';

            $this->ezvizVerificationType = null;

            $this->ezvizCaptchaImage = null;

            $this->ezvizCaptchaCode = '';

            $this->ezvizVerificationCode = '';

            $this->completeEzvizAuthentication();

            return;
        }

        throw new RuntimeException(
            'Respuesta de autenticación EZVIZ no reconocida.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Enviar CAPTCHA
    |--------------------------------------------------------------------------
    */

    public function submitEzvizCaptcha(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        abort_unless(
            $this->ezvizAuthStep === 'captcha_required',
            422
        );

        $this->getEzvizAuthContext();

        $this->resetValidation('ezvizCaptchaCode');

        $this->validate([
            'ezvizCaptchaCode' => [
                'required',
                'string',
                'max:32',
            ],
        ]);

        try {
            $response = app(EzvizService::class)
                ->submitCaptcha(
                    challengeId: $this->ezvizChallengeId,

                    captchaCode: trim(
                        $this->ezvizCaptchaCode
                    )
                );

            $this->handleEzvizAuthResponse(
                $response
            );
        } catch (Throwable $exception) {
            $this->ezvizCaptchaCode = '';

            $this->addError(
                'ezvizCaptchaCode',
                'No se pudo validar el CAPTCHA. '
                    . 'Si el código expiró, reiniciá la autenticación.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Enviar código de verificación
    |--------------------------------------------------------------------------
    */

    public function verifyEzvizCode(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        abort_unless(
            $this->ezvizAuthStep === 'verification_required',
            422
        );

        $this->getEzvizAuthContext();

        $this->resetValidation(
            'ezvizVerificationCode'
        );

        $this->validate([
            'ezvizVerificationCode' => [
                'required',
                'string',
                'regex:/^[0-9]{4,8}$/',
            ],
        ]);

        try {
            $response = app(EzvizService::class)
                ->verifyCode(
                    challengeId: $this->ezvizChallengeId,

                    verificationCode: trim(
                        $this->ezvizVerificationCode
                    )
                );

            $this->handleEzvizAuthResponse(
                $response
            );
        } catch (Throwable $exception) {
            $this->ezvizVerificationCode = '';

            $this->addError(
                'ezvizVerificationCode',
                'No se pudo validar el código de verificación.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Completar autenticación
    |--------------------------------------------------------------------------
    */

    protected function completeEzvizAuthentication(): void
    {
        if ($this->ezvizTerminalStatus !== 'Bind') {
            throw new RuntimeException(
                'No se puede guardar la cuenta EZVIZ '
                    . 'sin vincular el terminal.'
            );
        }

        $context = $this->getEzvizAuthContext();

        $service = app(EzvizService::class);

        $createdAccount = false;

        /*
        |--------------------------------------------------------------------------
        | Crear cuenta si corresponde
        |--------------------------------------------------------------------------
        */

        if ($this->newCloudAccount) {
            $account = CloudAccount::create([
                'name' => $context['name'],

                'provider' => CloudAccount::PROVIDER_EZVIZ,

                'username' => decrypt(
                    $context['username']
                ),

                'password' => decrypt(
                    $context['password']
                ),

                'is_active' => true,
            ]);

            $createdAccount = true;
        } else {
            $account = $this->getEzvizAccount();
        }

        /*
        |--------------------------------------------------------------------------
        | Asociar sesión Python con cuenta Laravel
        |--------------------------------------------------------------------------
        */

        try {
            $service->bindSession(
                $account,
                $this->ezvizChallengeId
            );
        } catch (Throwable $exception) {
            if ($createdAccount) {
                $account->update([
                    'is_active' => false,

                    'last_error' =>
                    'No se pudo confirmar la sesión EZVIZ.',
                ]);
            }

            $this->resetEzvizAuth();

            $this->addError(
                'cloudAccountId',
                'No se pudo guardar la sesión EZVIZ.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Confirmar autenticación
        |--------------------------------------------------------------------------
        */

        $this->resetEzvizAuth();

        $this->cloudAccountId = $account->id;

        $this->newCloudAccount = false;

        $this->reset([
            'cloudAccountName',
            'cloudUsername',
            'cloudPassword',
        ]);

        unset($this->cloudAccounts);

        $this->ezvizTerminalStatus = 'Bind';

        $this->ezvizVerificationType = null;

        $this->ezvizAuthStep = 'authenticated';

        $this->resetValidation();

        /*
        |--------------------------------------------------------------------------
        | Consultar dispositivos disponibles
        |--------------------------------------------------------------------------
        */

        try {
            $this->cloudDevices = app(
                EzvizImportService::class
            )->listDevices($account);

            if (empty($this->cloudDevices)) {
                $this->addError(
                    'cloudAccountId',
                    'No se encontraron dispositivos en esta cuenta.'
                );
            }
        } catch (Throwable $exception) {
            $this->addError(
                'cloudAccountId',
                'La cuenta fue autenticada, pero no se pudieron '
                    . 'consultar sus dispositivos.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar autenticación
    |--------------------------------------------------------------------------
    */

    public function cancelEzvizAuthentication(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        $this->resetEzvizAuth();

        $this->resetCloudDevices();

        $this->cloudPassword = '';

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar dispositivo EZVIZ
    |--------------------------------------------------------------------------
    */

    public function selectEzvizDevice(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        abort_unless(
            $this->ezvizAuthStep === 'authenticated',
            422
        );

        $this->cloudChannels = [];

        $this->selectedChannels = [];

        $device = collect($this->cloudDevices)
            ->firstWhere('serial', $this->serialNumber);

        if (! $device) {
            $this->channelsCount = 1;

            return;
        }

        $this->name = ($device['name'] ?? null)
            ?: $this->serialNumber;

        $this->model = $device['model'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | Obtener canales disponibles
        |--------------------------------------------------------------------------
        */

        $this->cloudChannels = collect(
            $device['channels'] ?? []
        )
            ->filter(
                fn($channel) =>
                isset($channel['channel'])
                    && (int) $channel['channel'] >= 1
                    && (int) $channel['channel'] <= 256
            )
            ->unique(
                fn($channel) => (int) $channel['channel']
            )
            ->values()
            ->all();

        /*
        |--------------------------------------------------------------------------
        | Seleccionar todos los canales inicialmente
        |--------------------------------------------------------------------------
        */

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();

        $this->channelsCount = max(
            1,
            (int) collect($this->cloudChannels)
                ->max('channel')
        );

        /*
        |--------------------------------------------------------------------------
        | Determinar tipo de dispositivo
        |--------------------------------------------------------------------------
        */

        $this->type = $this->channelsCount > 1
            ? Device::TYPE_DVR
            : Device::TYPE_IP_CAMERA;

        $this->resetValidation([
            'serialNumber',
            'selectedChannels',
            'name',
            'type',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar todos los canales EZVIZ
    |--------------------------------------------------------------------------
    */

    public function selectAllEzvizChannels(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        abort_unless(
            $this->ezvizAuthStep === 'authenticated',
            422
        );

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();

        $this->resetValidation('selectedChannels');
    }

    /*
    |--------------------------------------------------------------------------
    | Deseleccionar todos los canales EZVIZ
    |--------------------------------------------------------------------------
    */

    public function clearEzvizChannels(): void
    {
        $this->authorizeEzviz();

        abort_if($this->deviceId !== null, 422);

        $this->selectedChannels = [];

        $this->resetValidation('selectedChannels');
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar dispositivo EZVIZ
    |--------------------------------------------------------------------------
    */

    protected function saveEzviz(): void
    {
        $this->authorizeEzviz();

        $site = $this->getSite();

        /*
        |--------------------------------------------------------------------------
        | Editar dispositivo existente
        |--------------------------------------------------------------------------
        */

        if ($this->deviceId) {
            $device = $site->devices()
                ->findOrFail($this->deviceId);

            $this->authorize('update', $device);

            if (! $device->usesEzviz()) {
                throw ValidationException::withMessages([
                    'connectionType' =>
                    'No se permite convertir un dispositivo '
                        . 'existente a EZVIZ Cloud.',
                ]);
            }

            $this->validate([
                'name' => 'required|string|max:255',

                'model' => 'nullable|string|max:255',

                'notes' => 'nullable|string|max:5000',
            ]);

            $device->update([
                'name' => trim($this->name),

                'model' => $this->model ?: null,

                'notes' => $this->notes ?: null,
            ]);

            $this->closeModal();

            $this->dispatch('devices-updated');

            session()->flash(
                'device-success',
                'Dispositivo EZVIZ actualizado correctamente.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Comprobar autenticación
        |--------------------------------------------------------------------------
        */

        if (
            $this->ezvizAuthStep !== 'authenticated'
            || $this->newCloudAccount
        ) {
            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'Primero debés autenticar la cuenta EZVIZ '
                    . 'y consultar sus dispositivos.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar importación
        |--------------------------------------------------------------------------
        */

        $this->validate([
            'cloudAccountId' => 'required|integer',

            'serialNumber' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9-]+$/',
            ],

            'name' => 'required|string|max:255',

            'type' => [
                'required',

                Rule::in([
                    Device::TYPE_DVR,
                    Device::TYPE_NVR,
                    Device::TYPE_IP_CAMERA,
                ]),
            ],

            'model' => 'nullable|string|max:255',

            'selectedChannels' => [
                'required',
                'array',
                'min:1',
                'max:256',
            ],

            'selectedChannels.*' => [
                'required',
                'integer',
                'min:1',
                'max:256',
                'distinct',
            ],

            'isActive' => 'boolean',

            'notes' => 'nullable|string|max:5000',
        ]);

        $account = $this->getEzvizAccount();

        /*
        |--------------------------------------------------------------------------
        | Importar dispositivo
        |--------------------------------------------------------------------------
        */

        try {
            $device = app(EzvizImportService::class)
                ->import(
                    site: $site,

                    account: $account,

                    serial: $this->serialNumber,

                    selectedChannels: $this->selectedChannels,

                    data: [
                        'name' => trim($this->name),

                        'type' => $this->type,

                        'model' => $this->model ?: null,

                        'is_active' => $this->isActive,

                        'notes' => $this->notes ?: null,
                    ]
                );
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->addError(
                'serialNumber',
                'No se pudo importar el dispositivo EZVIZ.'
            );

            return;
        }

        $camerasCount = $device->cameras()->count();

        $this->closeModal();

        $this->dispatch('devices-updated');

        session()->flash(
            'device-success',
            'Dispositivo EZVIZ importado correctamente. '
                . "Se agregaron {$camerasCount} cámaras."
        );
    }
}
