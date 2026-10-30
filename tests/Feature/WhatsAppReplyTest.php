<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AiReplyDraft;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\WhatsAppSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppReplyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(18, 0));
        Http::preventStrayRequests();
        config(['whatsapp.app_id' => 'app', 'whatsapp.app_secret' => 'test-secret', 'whatsapp.verify_token' => 'verify-token', 'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654', 'whatsapp.company_key' => 'farmasoma', 'whatsapp.default_campaign_key' => null, 'whatsapp.access_token' => 'test-token', 'whatsapp.api_version' => 'v26.0']);
    }

    private function user(string $role = 'superadmin'): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function conversation(?Company $company = null, string $recipient = '525512345678'): Conversation
    {
        $company ??= Company::firstOrCreate(['source_key' => 'farmasoma'], ['name' => 'Farmasoma', 'status' => 'active']);
        $conversation = Conversation::create(['company_id' => $company->id, 'channel' => 'whatsapp', 'phone_number_id' => '123456', 'wa_id' => $recipient, 'contact_name' => 'Contacto', 'last_message' => 'Hola', 'last_message_at' => now()->subMinutes(5)]);
        $conversation->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Hola', 'provider_id' => 'wamid.in.'.Str::uuid(), 'sent_at' => now()->subMinutes(5), 'received_at' => now()]);

        return $conversation;
    }

    private function payload(?string $id = null, array $extra = []): array
    {
        return array_merge(['body' => 'Respuesta de prueba', 'request_id' => $id ?? (string) Str::uuid()], $extra);
    }

    private function endpoint(Conversation $conversation): string
    {
        return '/marketing/conversations/'.$conversation->id.'/reply';
    }

    private function deliveryCallback(string $id, string $state, string $recipient = '525512345678', ?string $requestId = null, array $extra = [])
    {
        $status = array_merge(['id' => $id, 'status' => $state, 'recipient_id' => $recipient, 'timestamp' => (string) now()->timestamp, 'biz_opaque_callback_data' => $requestId], $extra);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'], 'statuses' => [$status]]]]]]];
        $body = json_encode($payload);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-secret')], $body);
    }

    public function test_send_reserves_before_http_and_ignores_client_destination(): void
    {
        $conversation = $this->conversation();
        $user = $this->user();
        $requestId = (string) Str::uuid();
        Http::fake(function ($request) use ($conversation, $requestId) {
            $this->assertDatabaseHas('messages', ['request_id' => $requestId, 'delivery_status' => 'sending', 'conversation_id' => $conversation->id]);
            $this->assertSame('https://graph.facebook.com/v26.0/123456/messages', $request->url());
            $this->assertSame('525512345678', $request['to']);
            $this->assertSame($requestId, $request['biz_opaque_callback_data']);
            $this->assertSame('Respuesta de prueba', $request['text']['body']);
            $this->assertSame(['Bearer test-token'], $request->header('Authorization'));

            return Http::response(['messages' => [['id' => 'wamid.out']]], 200);
        });
        $this->actingAs($user)->postJson($this->endpoint($conversation), $this->payload($requestId, ['to' => '11111111111', 'body' => '  Respuesta de prueba  ']))->assertOk()->assertJsonPath('delivery_status', 'sent');
        $this->assertDatabaseHas('messages', ['provider_id' => 'wamid.out', 'direction' => 'out', 'author_type' => 'human', 'user_id' => $user->id]);
        $this->assertSame('Respuesta de prueba', $conversation->fresh()->last_message);
        $this->assertSame(1, Activity::where('type', 'whatsapp_reply')->count());
        Http::assertSentCount(1);
    }

    public function test_repeated_request_does_not_send_again_and_conflicting_body_is_rejected(): void
    {
        $conversation = $this->conversation();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
        $payload = $this->payload();
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $payload)->assertOk();
        $this->postJson($this->endpoint($conversation), $payload)->assertOk();
        $this->postJson($this->endpoint($conversation), array_merge($payload, ['body' => 'Otra respuesta']))->assertStatus(409);
        $this->assertSame(1, Message::where('direction', 'out')->count());
        Http::assertSentCount(1);
    }

    public function test_expired_or_future_inbound_does_not_open_window_using_received_time(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        $this->actingAs($this->user());
        foreach ([now()->subHours(24), now()->addMinutes(1)] as $time) {
            $conversation->messages()->update(['sent_at' => $time, 'received_at' => now()]);
            $this->postJson($this->endpoint($conversation), $this->payload())->assertUnprocessable();
        }
        $this->assertSame(0, Message::where('direction', 'out')->count());
        Http::assertNothingSent();
    }

    public function test_missing_token_other_tenant_and_wrong_receiver_do_not_send(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        $this->actingAs($this->user());
        config(['whatsapp.access_token' => null]);
        $this->postJson($this->endpoint($conversation), $this->payload())->assertUnprocessable();
        config(['whatsapp.access_token' => 'test-token']);
        $conversation->update(['phone_number_id' => '000000']);
        $this->postJson($this->endpoint($conversation), $this->payload())->assertUnprocessable();
        $other = Company::create(['name' => 'Otra', 'status' => 'active']);
        $this->postJson($this->endpoint($this->conversation($other)), $this->payload())->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_only_authorized_advisors_can_send_and_inactive_users_are_blocked(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        $assigned = $this->user('asesor');
        $conversation->update(['assigned_to' => $assigned->id]);
        $this->actingAs($this->user('viewer'))->postJson($this->endpoint($conversation), $this->payload())->assertForbidden();
        $this->actingAs($this->user('asesor'))->postJson($this->endpoint($conversation), $this->payload())->assertForbidden();
        $assigned->update(['active' => false]);
        $this->actingAs($assigned)->postJson($this->endpoint($conversation), $this->payload())->assertRedirect();
        Http::assertNothingSent();
    }

    public function test_draft_must_belong_to_same_conversation_and_user_and_is_consumed_once(): void
    {
        $conversation = $this->conversation();
        $other = $this->conversation(recipient: '525512345679');
        $user = $this->user();
        $draft = AiReplyDraft::create(['conversation_id' => $other->id, 'user_id' => $user->id, 'body' => 'Borrador', 'model' => 'test-model']);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.draft']]])]);
        $this->actingAs($user)->postJson($this->endpoint($conversation), $this->payload(extra: ['draft_id' => $draft->id]))->assertUnprocessable();
        $draft->update(['conversation_id' => $conversation->id, 'user_id' => $this->user()->id]);
        $this->postJson($this->endpoint($conversation), $this->payload(extra: ['draft_id' => $draft->id]))->assertUnprocessable();
        $draft->update(['user_id' => $user->id]);
        $payload = $this->payload(extra: ['draft_id' => $draft->id, 'body' => 'Borrador revisado por el asesor']);
        $this->postJson($this->endpoint($conversation), $payload)->assertOk();
        $this->postJson($this->endpoint($conversation), $payload)->assertOk();
        $this->postJson($this->endpoint($conversation), $this->payload(extra: ['draft_id' => $draft->id]))->assertUnprocessable();
        $this->assertNotNull($draft->fresh()->used_at);
        $this->assertDatabaseHas('messages', ['provider_id' => 'wamid.draft', 'author_type' => 'ai_assisted']);
        Http::assertSentCount(1);
    }

    public function test_ambiguous_transport_is_preserved_and_not_retried(): void
    {
        $conversation = $this->conversation();
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('SENSITIVE PROVIDER TOKEN');
        });
        $payload = $this->payload();
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $payload)->assertStatus(503)->assertJsonPath('delivery_status', 'unknown')->assertDontSee('SENSITIVE');
        $this->postJson($this->endpoint($conversation), $payload)->assertStatus(503);
        $this->assertSame(1, $calls);
        $this->assertSame('Hola', $conversation->fresh()->last_message);
        $this->assertDatabaseHas('messages', ['request_id' => $payload['request_id'], 'failure_code' => 'transport_unknown']);
    }

    public function test_provider_failure_is_sanitized_and_5xx_is_unknown(): void
    {
        $conversation = $this->conversation();
        Http::fakeSequence()->push(['error' => ['code' => 190, 'message' => 'SENSITIVE SECRET']], 400)->push(['error' => ['message' => 'SENSITIVE SECRET']], 500);
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $this->payload())->assertUnprocessable()->assertJsonPath('delivery_status', 'failed')->assertDontSee('SENSITIVE');
        $this->postJson($this->endpoint($conversation), $this->payload())->assertStatus(503)->assertJsonPath('delivery_status', 'unknown')->assertDontSee('SENSITIVE');
        $this->assertDatabaseHas('messages', ['failure_code' => 'meta_190', 'delivery_status' => 'failed']);
        $this->assertSame(0, Activity::where('type', 'whatsapp_reply')->count());
        Http::assertSentCount(2);
    }

    public function test_status_callbacks_require_recipient_and_do_not_regress_or_create_leads(): void
    {
        $conversation = $this->conversation();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.status']]])]);
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $this->payload())->assertOk();
        $this->deliveryCallback('wamid.status', 'read', '11111111111')->assertOk()->assertJsonPath('ignored', 1);
        $this->assertSame('sent', Message::where('provider_id', 'wamid.status')->value('delivery_status'));
        $this->deliveryCallback('wamid.status', 'read')->assertOk()->assertJsonPath('statuses', 1);
        $this->deliveryCallback('wamid.status', 'sent')->assertOk()->assertJsonPath('duplicates', 1);
        $this->deliveryCallback('wamid.status', 'failed', extra: ['errors' => [['code' => 131000, 'message' => 'SECRET']]])->assertOk();
        $this->assertSame('read', Message::where('provider_id', 'wamid.status')->value('delivery_status'));
        $this->deliveryCallback('wamid.nonexistent', 'sent')->assertOk()->assertJsonPath('ignored', 1);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_early_callback_is_correlated_and_http_response_does_not_downgrade(): void
    {
        $conversation = $this->conversation();
        $requestId = (string) Str::uuid();
        Http::fake(function () use ($requestId) {
            $this->deliveryCallback('wamid.early', 'read', requestId: $requestId)->assertOk()->assertJsonPath('statuses', 1);

            return Http::response(['messages' => [['id' => 'wamid.early']]]);
        });
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $this->payload($requestId))->assertOk()->assertJsonPath('delivery_status', 'read');
        $this->assertSame(1, Activity::where('type', 'whatsapp_reply')->count());
        Http::assertSentCount(1);
    }

    public function test_failed_callback_before_api_response_never_marks_the_message_as_accepted(): void
    {
        $conversation = $this->conversation();
        $requestId = (string) Str::uuid();
        Http::fake(function () use ($requestId) {
            $this->deliveryCallback('wamid.early-failure', 'failed', requestId: $requestId, extra: ['errors' => [['code' => 131047]]])->assertOk()->assertJsonPath('statuses', 1);

            return Http::response(['messages' => [['id' => 'wamid.early-failure']]]);
        });
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $this->payload($requestId))->assertUnprocessable()->assertJsonPath('delivery_status', 'failed');
        $message = Message::where('request_id', $requestId)->firstOrFail();
        $this->assertNull($message->sent_at);
        $this->assertNull(data_get($message->metadata, 'accepted_recorded'));
        $this->assertSame('meta_131047', $message->failure_code);
        $this->assertSame('Hola', $conversation->fresh()->last_message);
        $this->assertSame(0, Activity::where('type', 'whatsapp_reply')->count());
        Http::assertSentCount(1);
    }

    public function test_late_callback_keeps_original_send_time_and_newer_inbound_preview(): void
    {
        $conversation = $this->conversation();
        $requestId = (string) Str::uuid();
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($this->user())->postJson($this->endpoint($conversation), $this->payload($requestId))->assertStatus(503)->assertJsonPath('delivery_status', 'unknown');
        $message = Message::where('request_id', $requestId)->firstOrFail();
        $reservedAt = $message->created_at->toDateTimeString();
        $this->travel(10)->minutes();
        $incoming = $conversation->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Mensaje entrante posterior', 'provider_id' => 'wamid.later-inbound', 'sent_at' => now(), 'received_at' => now()]);
        $conversation->update(['last_message' => $incoming->body, 'last_message_at' => $incoming->sent_at]);
        $this->travel(5)->minutes();
        $this->deliveryCallback('wamid.late-accepted', 'read', requestId: $requestId)->assertOk()->assertJsonPath('statuses', 1);
        $message->refresh();
        $this->assertSame('read', $message->delivery_status);
        $this->assertSame($reservedAt, $message->sent_at->toDateTimeString());
        $this->assertSame('Mensaje entrante posterior', $conversation->fresh()->last_message);
        $this->assertSame($incoming->id, $conversation->messages()->reorder()->orderByDesc('sent_at')->orderByDesc('id')->first()->id);
        $this->assertSame(1, Activity::where('type', 'whatsapp_reply')->count());
        Http::assertSentCount(1);
    }

    public function test_wrong_waba_phone_and_unsigned_status_do_not_modify_messages(): void
    {
        $conversation = $this->conversation();
        $message = $conversation->messages()->create(['direction' => 'out', 'type' => 'text', 'body' => 'Respuesta', 'provider_id' => 'wamid.secure', 'delivery_status' => 'sent', 'sent_at' => now()]);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'], 'statuses' => [['id' => 'wamid.secure', 'status' => 'read', 'recipient_id' => '525512345678', 'timestamp' => (string) now()->timestamp]]]]]]]];
        $body = json_encode($payload);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'invalid'], $body)->assertForbidden();
        foreach (['waba', 'phone'] as $wrong) {
            $invalid = $payload;
            if ($wrong === 'waba') {
                $invalid['entry'][0]['id'] = '111111';
            } else {
                $invalid['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '111111';
            }
            $body = json_encode($invalid);
            $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-secret')], $body)->assertOk()->assertJsonPath('ignored', 1);
        }
        $this->assertSame('sent', $message->fresh()->delivery_status);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_duplicate_request_cannot_be_reused_for_another_conversation(): void
    {
        $first = $this->conversation();
        $other = $this->conversation(recipient: '525512345679');
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.once']]])]);
        $payload = $this->payload();
        $this->actingAs($this->user())->postJson($this->endpoint($first), $payload)->assertOk();
        $this->postJson($this->endpoint($other), $payload)->assertStatus(409);
        Http::assertSentCount(1);
    }

    public function test_window_status_does_not_include_secrets(): void
    {
        $status = app(WhatsAppSender::class)->status($this->conversation());
        $this->assertTrue($status['ready']);
        $this->assertTrue($status['window_open']);
        $this->assertStringNotContainsString('test-token', json_encode($status));
    }
}
