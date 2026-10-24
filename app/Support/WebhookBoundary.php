<?php

namespace App\Support;

final class WebhookBoundary
{
    public static function reject(string $target, string $method, ?string $length = null): ?array
    {
        $path = explode('?', $target, 2)[0];

        if ($path !== '/api/webhooks/whatsapp' || str_contains($target, '#')) {
            return [404, 'Ruta no disponible.'];
        }

        if (! in_array($method, ['GET', 'POST'], true)) {
            return [405, 'Método no permitido.'];
        }

        if ($length !== null && (! ctype_digit($length) || strlen($length) > 12)) {
            return [400, 'Longitud no válida.'];
        }

        if ($length !== null && (int) $length > 1024 * 1024) {
            return [413, 'El contenido excede el límite.'];
        }

        return null;
    }
}
