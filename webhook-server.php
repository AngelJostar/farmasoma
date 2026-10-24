<?php

use App\Support\WebhookBoundary;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

// Dedicated PHP entry point: no page, login, static asset or other API is exposed.
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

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
    $response->headers->set('Cache-Control', 'no-store');
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable $error) {
    error_log('Farmasoma: el receptor no pudo completar la solicitud.');
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'No se pudo completar la solicitud.']);
}
