<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppReceiver;
use Illuminate\Http\Request;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = (string) config('whatsapp.verify_token');
        abort_if($token === '', 503);
        // PHP converts dots in query keys to underscores.
        $provided = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless($request->query('hub_mode') === 'subscribe' && is_string($provided) && hash_equals($token, $provided) && is_string($challenge) && strlen($challenge) > 0 && strlen($challenge) <= 1024, 403);

        return response($challenge)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WhatsAppReceiver $receiver)
    {
        $secret = (string) config('whatsapp.app_secret');
        abort_if($secret === '', 503);
        $body = $request->getContent();
        abort_if(strlen($body) > 1024 * 1024, 413);
        $signature = $request->header('X-Hub-Signature-256');
        abort_unless(is_string($signature) && hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature), 403);
        $payload = json_decode($body, true);
        abort_unless(is_array($payload), 400);

        return response()->json($receiver->receive($payload));
    }
}
