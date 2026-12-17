<?php

namespace App\Http\Controllers\Streaming;

use App\Http\Controllers\Controller;
use App\Models\CameraStream;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MediaMTXController extends Controller
{
    public function webrtc(
        Request $request,
        string $path,
        ?string $resource = null
    ) {
        $stream = CameraStream::query()
            ->active()
            ->where('mediamtx_path', $path)
            ->whereHas('camera', function ($query) {
                $query->active()
                    ->whereHas('device', function ($query) {
                        $query->where('is_active', true)
                            ->whereHas('site', function ($query) {
                                $query->where('is_active', true);
                            });
                    });
            })
            ->firstOrFail();

        abort_unless(
            $stream->canBeAccessedBy($request->user()),
            403
        );

        $resource = $resource ?? '';

        abort_unless(
            preg_match(
                '~^(?:|reader\.js|whep(?:/[a-zA-Z0-9_-]+)?)$~D',
                $resource
            ),
            404
        );

        $url = rtrim(
            config('mediamtx.webrtc_internal_url'),
            '/'
        ) . '/' . rawurlencode($path) . '/' . $resource;

        $headers = [];

        foreach (
            [
                'Content-Type',
                'Accept',
                'If-Match',
            ] as $header
        ) {
            if ($request->hasHeader($header)) {
                $headers[$header] = $request->header($header);
            }
        }

        $upstream = Http::withHeaders($headers)
            ->connectTimeout(5)
            ->timeout(30)
            ->withoutRedirecting()
            ->send($request->method(), $url, [
                'body' => $request->getContent(),
            ]);

        $body = $upstream->body();

        /*
        |--------------------------------------------------------------------------
        | Personalizar reproductor WebRTC
        |--------------------------------------------------------------------------
        */

        if (
            $resource === ''
            && $upstream->successful()
            && str_contains(
                $upstream->header('Content-Type') ?? '',
                'text/html'
            )
        ) {
            $baseUrl = '/webrtc/' . rawurlencode($path) . '/';

            $body = str_replace(
                'src="./reader.js"',
                'src="' . $baseUrl . 'reader.js"',
                $body
            );

            $body = str_replace(
                'new URL("whep", window.location.href)',
                'new URL("' . $baseUrl . 'whep", window.location.origin)',
                $body
            );

            $body = $this->customizePlayer(
                $body,
                str_starts_with(
                    $path,
                    'site-2-device-10-camera-'
                )
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Respuesta del proxy
        |--------------------------------------------------------------------------
        */

        $response = response(
            $body,
            $upstream->status()
        );

        foreach (
            [
                'Content-Type',
                'ETag',
                'Accept-Patch',
                'Link',
            ] as $header
        ) {
            if ($upstream->header($header)) {
                $response->header(
                    $header,
                    $upstream->header($header)
                );
            }
        }

        if ($location = $upstream->header('Location')) {
            $locationPath = parse_url(
                $location,
                PHP_URL_PATH
            );

            $prefix = '/' . $path . '/';

            if (
                is_string($locationPath)
                && str_starts_with($locationPath, $prefix)
            ) {
                $response->header(
                    'Location',
                    '/webrtc' . $locationPath
                );
            }
        }

        return $response->header(
            'Cache-Control',
            'private, no-store'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Personalizar interfaz del reproductor
    |--------------------------------------------------------------------------
    */

    protected function customizePlayer(
        string $html,
        bool $correctAspectRatio = false
    ): string {

        $styles = <<<'HTML'

<style>

    #message {
        display: none !important;
    }

    #atalaya-loading {
        position: fixed;
        inset: 0;
        z-index: 9999;

        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;

        gap: 12px;
        padding: 20px;

        background: #09090b;
        color: #ffffff;

        font-family: Arial, sans-serif;
        text-align: center;

        pointer-events: none;
    }

    #atalaya-loading[hidden] {
        display: none !important;
    }

    .atalaya-spinner {
        width: 36px;
        height: 36px;

        border: 3px solid rgba(255, 255, 255, 0.12);
        border-top-color: #3b82f6;

        border-radius: 50%;

        animation: atalaya-spin 0.9s linear infinite;
    }

    @keyframes atalaya-spin {
        to {
            transform: rotate(360deg);
        }
    }

    #atalaya-loading-title {
        font-size: 14px;
        font-weight: 600;
    }

    #atalaya-loading-description {
        font-size: 11px;
        color: #a1a1aa;
    }

    #atalaya-loading-error {
        display: none;

        width: 38px;
        height: 38px;

        color: #f59e0b;
    }

    #atalaya-loading.is-error .atalaya-spinner {
        display: none;
    }

    #atalaya-loading.is-error #atalaya-loading-error {
        display: block;
    }

</style>

HTML;

        /*
        |--------------------------------------------------------------------------
        | Corregir relación de aspecto de video anamórfico
        |--------------------------------------------------------------------------
        */

        if ($correctAspectRatio) {

            $styles .= <<<'HTML'

<style>

    html,
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        overflow: hidden;
        background: #000000;
    }

    video {
        position: absolute !important;

        top: 50% !important;
        left: 50% !important;

        right: auto !important;
        bottom: auto !important;

        width: min(100vw, 177.7778vh) !important;
        height: min(100vh, 56.25vw) !important;

        max-width: none !important;
        max-height: none !important;

        margin: 0 !important;

        transform: translate(-50%, -50%) !important;

        object-fit: fill !important;
        object-position: center !important;

        aspect-ratio: 16 / 9 !important;

        background: #000000;
    }

</style>

HTML;
        }

        /*
        |--------------------------------------------------------------------------
        | Interfaz de carga
        |--------------------------------------------------------------------------
        */

        $player = <<<'HTML'

<div id="atalaya-loading">

    <div class="atalaya-spinner"></div>

    <svg
        id="atalaya-loading-error"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.5"
    >
        <path
            stroke-linecap="round"
            stroke-linejoin="round"
            d="M12 9v4m0 4h.01M10.3 3.9 2.5 17.4A2 2 0 0 0 4.2 20.5h15.6a2 2 0 0 0 1.7-3.1L13.7 3.9a2 2 0 0 0-3.4 0Z"
        />
    </svg>

    <div id="atalaya-loading-title">
        Conectando con la cámara...
    </div>

    <div id="atalaya-loading-description">
        Esperando señal de video
    </div>

</div>

<script>

(function () {

    const overlay = document.getElementById(
        'atalaya-loading'
    );

    const title = document.getElementById(
        'atalaya-loading-title'
    );

    const description = document.getElementById(
        'atalaya-loading-description'
    );

    const video = document.querySelector('video');

    if (!overlay || !video) {
        if (overlay) {
            overlay.hidden = true;
        }
        return;
    }

    const connectionTimeout = 120000;

    let startedAt = Date.now();

    let hasPlayed = false;

    let lastVideoTime = -1;

    let lastProgressAt = Date.now();

    /*
    |--------------------------------------------------------------------------
    | Mostrar carga
    |--------------------------------------------------------------------------
    */

    function showLoading(reconnecting = false) {

        if (overlay.hidden) {
            startedAt = Date.now();
        }

        overlay.hidden = false;

        overlay.classList.remove('is-error');

        title.textContent = reconnecting
            ? 'Reconectando con la cámara...'
            : 'Conectando con la cámara...';

        description.textContent =
            'Esperando señal de video';
    }

    /*
    |--------------------------------------------------------------------------
    | Ocultar carga
    |--------------------------------------------------------------------------
    */

    function hideLoading() {

        hasPlayed = true;

        overlay.hidden = true;

        overlay.classList.remove('is-error');
    }

    /*
    |--------------------------------------------------------------------------
    | Mostrar error
    |--------------------------------------------------------------------------
    */

    function showError() {

        overlay.hidden = false;

        overlay.classList.add('is-error');

        title.textContent =
            'No se pudo conectar con la cámara';

        description.textContent =
            'Seguimos intentando establecer la conexión.';
    }

    /*
    |--------------------------------------------------------------------------
    | Eventos del reproductor
    |--------------------------------------------------------------------------
    */

    video.addEventListener('playing', function () {

        lastProgressAt = Date.now();

        hideLoading();
    });

    video.addEventListener('waiting', function () {

        if (!hasPlayed) {
            showLoading();
        }
    });

    video.addEventListener('emptied', function () {

        showLoading(hasPlayed);
    });

    video.addEventListener('ended', function () {

        showLoading(hasPlayed);
    });

    /*
    |--------------------------------------------------------------------------
    | Supervisar reproducción
    |--------------------------------------------------------------------------
    */

    function checkVideo() {

        const now = Date.now();

        const currentTime = video.currentTime;

        const progressing =
            currentTime !== lastVideoTime
            && video.readyState >= 2
            && !video.paused
            && !video.ended;

        if (progressing) {

            lastVideoTime = currentTime;

            lastProgressAt = now;

            hideLoading();

            return;
        }

        lastVideoTime = currentTime;

        /*
        |--------------------------------------------------------------------------
        | Detectar pérdida de video
        |--------------------------------------------------------------------------
        */

        if (
            hasPlayed
            && overlay.hidden
            && !video.paused
            && now - lastProgressAt > 5000
        ) {

            showLoading(true);
        }

        /*
        |--------------------------------------------------------------------------
        | Controlar tiempo máximo de espera visual
        |--------------------------------------------------------------------------
        */

        if (!overlay.hidden) {

            const elapsed = now - startedAt;

            if (elapsed >= connectionTimeout) {

                showError();

            } else if (elapsed >= 30000) {

                description.textContent =
                    'La cámara está tardando más de lo habitual.';

            } else if (elapsed >= 10000) {

                description.textContent =
                    'Estableciendo conexión de video...';
            }
        }
    }

    const monitor = setInterval(
        checkVideo,
        1000
    );

    window.addEventListener('pagehide', function () {

        clearInterval(monitor);
    });

    checkVideo();

})();

</script>

HTML;

        /*
        |--------------------------------------------------------------------------
        | Incorporar estilos
        |--------------------------------------------------------------------------
        */

        if (stripos($html, '</head>') !== false) {

            $html = str_ireplace(
                '</head>',
                $styles . '</head>',
                $html
            );
        } else {

            $html = $styles . $html;
        }

        /*
        |--------------------------------------------------------------------------
        | Incorporar interfaz de carga
        |--------------------------------------------------------------------------
        */

        if (stripos($html, '</body>') !== false) {

            $html = str_ireplace(
                '</body>',
                $player . '</body>',
                $html
            );
        } else {

            $html .= $player;
        }

        return $html;
    }
}
