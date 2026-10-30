<?php

use App\Support\WebhookBoundary;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

// Dedicated entry point: only the approved static privacy notice and WhatsApp webhook are public.
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Serve one fixed document without booting Laravel or exposing a directory.
$target = $_SERVER['REQUEST_URI'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (explode('?', $target, 2)[0] === '/aviso-de-privacidad' && ! str_contains($target, '#')) {
    if (! in_array($method, ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $document = __DIR__.'/entregables/aviso-privacidad/aviso-de-privacidad.html';
    if (! is_readable($document)) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        if ($method === 'GET') {
            echo 'Aviso de privacidad temporalmente no disponible.';
        }
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    // Preserve the approved document and visible privacy contact through Cloudflare.
    header('Cache-Control: no-store, no-transform');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    header('Referrer-Policy: no-referrer');
    header('Content-Length: '.filesize($document));
    if ($method === 'GET') {
        readfile($document);
    }
    exit;
}

require __DIR__.'/app/Support/WebhookBoundary.php';

$violation = WebhookBoundary::reject(
    $_SERVER['REQUEST_URI'] ?? '',
    $_SERVER['REQUEST_METHOD'] ?? '',
    $_SERVER['CONTENT_LENGTH'] ?? null,
);

if ($violation) {
    http_response_code($violation[0]);
    header('Content-Type: application/json; charset=utf-8');
    if ($violation[0] === 405) {
        header('Allow: GET, POST');
    }
    echo json_encode(['error' => $violation[1]], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $app['config']->set('app.debug', false);
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $request = Request::capture();
    $response = $kernel->handle($request);
    // Record delivery results without request URLs, credentials, senders, or message contents.
    $delivery = ['method' => $method, 'status' => $response->getStatusCode()];
    if ($method === 'POST' && $response->getStatusCode() === 200) {
        $result = json_decode($response->getContent(), true);
        foreach (['received', 'duplicates', 'ignored'] as $count) {
            if (is_array($result) && isset($result[$count]) && is_int($result[$count])) {
                $delivery[$count] = $result[$count];
            }
        }
    }
    error_log('Farmasoma webhook result: '.json_encode($delivery), 4);
    $response->headers->set('Cache-Control', 'no-store');
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable $error) {
    error_log('Farmasoma: el receptor no pudo completar la solicitud.');
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'No se pudo completar la solicitud.']);
}
