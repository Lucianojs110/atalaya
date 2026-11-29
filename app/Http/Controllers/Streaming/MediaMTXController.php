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
        }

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
}
