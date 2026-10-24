<?php

namespace Tests\Unit;

use App\Support\WebhookBoundary;
use PHPUnit\Framework\TestCase;

class WebhookBoundaryTest extends TestCase
{
    public function test_only_exact_webhook_route_can_reach_laravel(): void
    {
        foreach (['/', '/login', '/marketing', '/.env', '/api/session', '/api/webhooks/whatsapp/', '/%61pi/webhooks/whatsapp', '//api/webhooks/whatsapp', '/api/webhooks/whatsapp#fragment'] as $path) {
            $this->assertSame(404, WebhookBoundary::reject($path, 'GET')[0]);
        }
        $this->assertNull(WebhookBoundary::reject('/api/webhooks/whatsapp?hub.mode=subscribe', 'GET'));
        $this->assertNull(WebhookBoundary::reject('/api/webhooks/whatsapp', 'POST', '1048576'));
    }

    public function test_unsupported_methods_and_oversized_payloads_are_rejected(): void
    {
        foreach (['PUT', 'DELETE', 'PATCH', 'OPTIONS', 'HEAD'] as $method) {
            $this->assertSame(405, WebhookBoundary::reject('/api/webhooks/whatsapp', $method)[0]);
        }
        $this->assertSame(413, WebhookBoundary::reject('/api/webhooks/whatsapp', 'POST', '1048577')[0]);
        $this->assertSame(400, WebhookBoundary::reject('/api/webhooks/whatsapp', 'POST', 'invalid')[0]);
    }
}
