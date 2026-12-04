<?php

namespace App\Services\P2p;

use App\Models\CloudAccount;
use App\Models\CameraStream;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EzvizService
{
    protected function client(): PendingRequest
    {
        return Http::baseUrl(
            rtrim(config('services.ezviz.url'), '/')
        )
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(
                config('services.ezviz.timeout', 60)
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Estado del servicio
    |--------------------------------------------------------------------------
    */

    public function health(): array
    {
        return $this->client()
            ->get('/health')
            ->throw()
            ->json();
    }

    /*
    |--------------------------------------------------------------------------
    | Autenticación
    |--------------------------------------------------------------------------
    */

    public function login(
        string $username,
        string $password,
        ?int $accountId = null
    ): array {
        $response = $this->client()
            ->post('/auth/login', [
                'account_id' => $accountId,
                'username' => $username,
                'password' => $password,
            ])
            ->throw()
            ->json();

        return $this->validateAuthResponse($response);
    }

    /*
    |--------------------------------------------------------------------------
    | CAPTCHA
    |--------------------------------------------------------------------------
    */

    public function submitCaptcha(
        string $challengeId,
        string $captchaCode
    ): array {
        $response = $this->client()
            ->post('/auth/captcha', [
                'challenge_id' => $challengeId,
                'captcha_code' => $captchaCode,
            ])
            ->throw()
            ->json();

        return $this->validateAuthResponse($response);
    }

    /*
    |--------------------------------------------------------------------------
    | Código de verificación
    |--------------------------------------------------------------------------
    */

    public function verifyCode(
        string $challengeId,
        string $verificationCode
    ): array {
        $response = $this->client()
            ->post('/auth/verify', [
                'challenge_id' => $challengeId,
                'verification_code' => $verificationCode,
            ])
            ->throw()
            ->json();

        return $this->validateAuthResponse($response);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar respuesta de autenticación
    |--------------------------------------------------------------------------
    */

    protected function validateAuthResponse(
        mixed $response
    ): array {
        if (
            ! is_array($response)
            || ($response['success'] ?? false) !== true
        ) {
            throw new RuntimeException(
                'La autenticación EZVIZ no fue exitosa.'
            );
        }

        $status = $response['status'] ?? null;

        $terminalStatus = $response['terminal_status'] ?? null;

        $verificationType = $response['verification_type'] ?? null;

        $challengeId = $response['challenge_id'] ?? null;

        if (! in_array($status, [
            'captcha_required',
            'verification_required',
            'authenticated',
        ], true)) {
            throw new RuntimeException(
                'El servicio EZVIZ devolvió un estado de autenticación inválido.'
            );
        }

        if (
            ! is_string($challengeId)
            || trim($challengeId) === ''
        ) {
            throw new RuntimeException(
                'El servicio EZVIZ no devolvió un identificador de autenticación válido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Autenticación completada
        |--------------------------------------------------------------------------
        */

        if ($status === 'authenticated') {
            if ($terminalStatus !== 'Bind') {
                throw new RuntimeException(
                    'La cuenta EZVIZ está autenticada, '
                        . 'pero el terminal no está vinculado.'
                );
            }

            $response['verification_type'] = null;

            return $response;
        }

        /*
        |--------------------------------------------------------------------------
        | Verificación de vinculación del terminal
        |--------------------------------------------------------------------------
        */

        if (
            $terminalStatus === 'Login'
            || $verificationType === 'terminal_bind'
        ) {
            if (
                $status !== 'verification_required'
                || $terminalStatus !== 'Login'
                || $verificationType !== 'terminal_bind'
            ) {
                throw new RuntimeException(
                    'El servicio EZVIZ devolvió un estado '
                        . 'de vinculación inconsistente.'
                );
            }

            return $response;
        }

        /*
        |--------------------------------------------------------------------------
        | CAPTCHA o verificación inicial del login
        |--------------------------------------------------------------------------
        */

        if ($terminalStatus !== null) {
            throw new RuntimeException(
                'El servicio EZVIZ devolvió un estado '
                    . 'de terminal inesperado.'
            );
        }

        if (
            $verificationType !== null
            && $verificationType !== 'login'
        ) {
            throw new RuntimeException(
                'El tipo de verificación EZVIZ no es válido.'
            );
        }

        $response['terminal_status'] = null;
        $response['verification_type'] = 'login';

        return $response;
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar sesión autenticada
    |--------------------------------------------------------------------------
    */

    public function bindSession(
        CloudAccount $account,
        string $challengeId
    ): array {
        $this->validateAccount($account);

        $response = $this->client()
            ->post('/auth/bind', [
                'account_id' => $account->id,
                'challenge_id' => $challengeId,
                'username' => $account->username,
            ])
            ->throw()
            ->json();

        if (
            ! is_array($response)
            || ($response['success'] ?? false) !== true
        ) {
            throw new RuntimeException(
                'No se pudo guardar la sesión EZVIZ.'
            );
        }

        if (($response['status'] ?? null) !== 'authenticated') {
            throw new RuntimeException(
                'La sesión EZVIZ no está autenticada.'
            );
        }

        if (($response['terminal_status'] ?? null) !== 'Bind') {
            throw new RuntimeException(
                'No se puede guardar la sesión EZVIZ '
                    . 'porque el terminal no está vinculado.'
            );
        }

        if (
            ($response['account_id'] ?? null)
            !== (int) $account->id
        ) {
            throw new RuntimeException(
                'La sesión EZVIZ no corresponde a la cuenta solicitada.'
            );
        }

        $account->markConnected();

        return $response;
    }

    /*
    |--------------------------------------------------------------------------
    | Estado de la cuenta
    |--------------------------------------------------------------------------
    */

    public function accountStatus(
        CloudAccount $account
    ): array {
        $this->validateAccount($account);

        return $this->client()
            ->get("/accounts/{$account->id}/status")
            ->throw()
            ->json();
    }

    /*
    |--------------------------------------------------------------------------
    | Listar dispositivos
    |--------------------------------------------------------------------------
    */

    public function listDevices(
        CloudAccount $account
    ): array {
        $this->validateAccount($account);

        $response = $this->client()
            ->get("/accounts/{$account->id}/devices")
            ->throw()
            ->json();

        if (! ($response['success'] ?? false)) {
            throw new RuntimeException(
                'No se pudieron consultar los dispositivos EZVIZ. '
                    . 'Es posible que la cuenta requiera autenticación.'
            );
        }

        $account->markConnected();

        return $response['devices'] ?? [];
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar stream
    |--------------------------------------------------------------------------
    */

    public function startStream(
        CameraStream $stream
    ): array {
        $stream->loadMissing(
            'camera.device.cloudAccount'
        );

        $camera = $stream->camera;
        $device = $camera?->device;

        if (! $device || ! $device->isEzvizConfigured()) {
            throw new RuntimeException(
                'El dispositivo EZVIZ no está configurado.'
            );
        }

        if (
            ! $stream->is_active
            || ! $camera->is_active
            || ! $device->is_active
        ) {
            throw new RuntimeException(
                'El stream, la cámara o el dispositivo '
                    . 'están desactivados.'
            );
        }

        $account = $device->cloudAccount;

        $this->validateAccount($account);

        $path = $this->resolvePath($stream);

        $response = $this->client()
            ->post('/streams/start', [
                'account_id' => $account->id,
                'device_id' => $device->id,
                'serial' => $device->serial_number,
                'channel' => $camera->channel,
                'stream_type' => $this->resolveStreamType(
                    $stream
                ),
                'path' => $path,
            ])
            ->throw()
            ->json();

        if (! ($response['success'] ?? false)) {
            throw new RuntimeException(
                'No se pudo iniciar el stream EZVIZ.'
            );
        }

        if (($response['path'] ?? null) !== $path) {
            throw new RuntimeException(
                'El servicio EZVIZ devolvió una ruta inesperada.'
            );
        }

        $stream->update([
            'mediamtx_path' => $path,
            'last_checked_at' => now(),
            'last_error' => null,
        ]);

        return $response;
    }

    /*
    |--------------------------------------------------------------------------
    | Detener stream
    |--------------------------------------------------------------------------
    */

    public function stopStream(string $path): bool
    {
        $response = $this->client()
            ->post('/streams/stop', [
                'path' => $path,
            ]);

        if ($response->status() === 404) {
            return true;
        }

        return (bool) $response
            ->throw()
            ->json('success', false);
    }

    /*
    |--------------------------------------------------------------------------
    | Estado del stream
    |--------------------------------------------------------------------------
    */

    public function streamStatus(string $path): array
    {
        $response = $this->client()
            ->get('/streams/' . rawurlencode($path));

        if ($response->status() === 404) {
            return [
                'success' => true,
                'running' => false,
                'status' => 'stopped',
                'path' => $path,
            ];
        }

        return $response
            ->throw()
            ->json();
    }

    /*
    |--------------------------------------------------------------------------
    | Listar streams activos
    |--------------------------------------------------------------------------
    */

    public function listStreams(): array
    {
        return $this->client()
            ->get('/streams')
            ->throw()
            ->json();
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver ruta MediaMTX
    |--------------------------------------------------------------------------
    */

    public function resolvePath(
        CameraStream $stream
    ): string {
        $stream->loadMissing('camera.device');

        $camera = $stream->camera;
        $device = $camera->device;

        return sprintf(
            'ezviz-%d-%d-%d-%s',
            $device->cloud_account_id,
            $device->id,
            $camera->channel,
            $stream->type
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver calidad
    |--------------------------------------------------------------------------
    */

    protected function resolveStreamType(
        CameraStream $stream
    ): int {
        return match ($stream->type) {
            'main' => 1,
            'sub' => 2,

            default => throw new RuntimeException(
                'Tipo de stream EZVIZ no compatible.'
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Validar cuenta
    |--------------------------------------------------------------------------
    */

    protected function validateAccount(
        CloudAccount $account
    ): void {
        if (! $account->exists) {
            throw new RuntimeException(
                'La cuenta EZVIZ todavía no fue guardada.'
            );
        }

        if (! $account->isEzviz()) {
            throw new RuntimeException(
                'La cuenta no pertenece al proveedor EZVIZ.'
            );
        }

        if (! $account->is_active) {
            throw new RuntimeException(
                'La cuenta EZVIZ está desactivada.'
            );
        }

        if (! $account->hasCredentials()) {
            throw new RuntimeException(
                'La cuenta EZVIZ no tiene credenciales.'
            );
        }
    }
}
