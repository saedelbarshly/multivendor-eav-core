<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GzipMiddleware
{
    private const MIN_BYTES = 0;

    /**
     * Handle an incoming request.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->set('X-Gzip-MW', 'checked');
        if (!\function_exists('gzencode')) {
            $response->headers->set('X-Gzip-MW-Reason', 'zlib_missing');
            return $response;
        }
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            $response->headers->set('X-Gzip-MW-Reason', 'streamed_or_binary');
            return $response;
        }
        if ($response->headers->has('Content-Encoding')) {
            $response->headers->set('X-Gzip-MW-Reason', 'already_encoded');
            return $response;
        }
        $ae              = $request->headers->get('accept-encoding', '');
        $clientWantsGzip = stripos($ae, 'gzip') !== false;
        if (!$clientWantsGzip) {
            $response->headers->set('X-Gzip-MW-Reason', 'no_accept_encoding');
            return $response;
        }
        if (str_contains(strtolower($response->headers->get('cache-control', '')), 'no-transform')) {
            $response->headers->set('X-Gzip-MW-Reason', 'no_transform');
            return $response;
        }
        $content = $response->getContent();
        if ($content === null || strlen($content) < self::MIN_BYTES) {
            $response->headers->set('X-Gzip-MW-Reason', 'too_small');
            return $response;
        }
        $gz = @gzencode($content, 5);
        if ($gz === false) {
            $response->headers->set('X-Gzip-MW-Reason', 'gzencode_failed');
            return $response;
        }
        $response->setContent($gz);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', 'Accept-Encoding');
        $response->headers->set('Content-Length', (string) strlen($gz));
        $response->headers->remove('Transfer-Encoding');
        $response->headers->set('X-Gzip-MW', 'compressed');
        $response->headers->set('X-Gzip-MW-Reason', 'ok');

        return $response;
    }
}
