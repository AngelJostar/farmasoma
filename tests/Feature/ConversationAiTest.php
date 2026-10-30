<?php

namespace Tests\Feature;

use App\Models\AiReplyDraft;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConversationAiTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.api_key' => 'sk-test-not-a-real-key', 'ai.model' => 'gpt-5.4-mini']);
        Http::preventStrayRequests();
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role, 'active' => true]);
    }

    private function settings(array $changes = []): array
    {
        return array_replace(['enabled' => true, 'name' => 'Asistente Farmasoma', 'instructions' => 'Sé amable y breve.', 'knowledge' => 'Atendemos de lunes a viernes.', 'mode' => 'supervised', 'questions' => []], $changes);
    }

    private function conversation(array $changes = [], array $companyChanges = []): Conversation
    {
        $company = Company::create(array_replace(['name' => 'Farmasoma', 'industry' => 'Salud', 'status' => 'active', 'ai_settings' => $this->settings()], $companyChanges));

        $campaign = Campaign::firstOrCreate(['company_id' => $company->id, 'name' => 'Campaña Prueba'], ['status' => 'active', 'ai_settings' => $company->ai_settings]);
        return Conversation::create(array_replace(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'contact_name' => 'Contacto privado', 'wa_id' => '5215512345678', 'phone_number_id' => '1352206224650467', 'ai_paused' => false], $changes));
    }

    private function incoming(Conversation $conversation, array $changes = []): Message
    {
        return $conversation->messages()->create(array_replace(['direction' => 'in', 'body' => '¿Qué horario tienen?', 'sent_at' => now(), 'received_at' => now()], $changes));
    }

    private function completed(string $text = 'Nuestro horario es de lunes a viernes. Un asesor puede confirmar la hora de atención.'): array
    {
        return ['status' => 'completed', 'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]],
        ]];
    }

    private function draftUrl(Conversation $conversation): string
    {
        return route('marketing.conversations.ai-draft', $conversation);
    }

    private function controlUrl(Conversation $conversation): string
    {
        return route('marketing.conversations.agent', $conversation);
    }

    public function test_manager_saves_only_supervised_settings_without_contacting_a_provider(): void
    {
        Http::fake();
        $conversation = $this->conversation([], ['ai_settings' => null]);
        $payload = $this->settings(['endpoint' => 'https://untrusted.example.test', 'api_key' => 'never-store-this']);
        $this->actingAs($this->user())->patchJson(route('marketing.campaigns.agent.update', $conversation->campaign), $payload)
            ->assertOk()->assertJsonFragment(['message' => 'Configuración del agente guardada.']);
        $this->assertEquals($this->settings(), $conversation->campaign->fresh()->ai_settings);
        $this->assertSame(1, $conversation->fresh()->ai_revision);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertNothingSent();
    }

    public function test_settings_validate_limits_and_disallow_automatic_mode(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        $this->actingAs($this->user())->patchJson(route('marketing.campaigns.agent.update', $conversation->campaign), [
            'enabled' => 'maybe', 'name' => str_repeat('a', 101), 'instructions' => str_repeat('a', 4001),
            'knowledge' => str_repeat('a', 12001), 'mode' => 'automatic',
        ])->assertUnprocessable()->assertJsonValidationErrors(['enabled', 'name', 'instructions', 'knowledge', 'mode']);
        $this->assertEquals($this->settings(), $conversation->campaign->fresh()->ai_settings);
        Http::assertNothingSent();
    }

    public function test_advisor_and_viewer_cannot_change_company_agent_settings(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        foreach (['asesor', 'viewer'] as $role) {
            $this->actingAs($this->user($role))->patchJson(route('marketing.campaigns.agent.update', $conversation->campaign), $this->settings())->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_draft_uses_only_current_conversation_and_safe_company_context_without_sending_a_message(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completed())]);
        $user = $this->user('asesor');
        $conversation = $this->conversation(['assigned_to' => $user->id], [
            'phone' => '+525555550001', 'email' => 'private@company.test',
            'channels' => ['whatsapp' => ['access_token' => 'private-channel-token']],
        ]);
        $other = $this->conversation([], ['name' => 'Empresa ajena', 'ai_settings' => $this->settings(['knowledge' => 'Secreto comercial ajeno'])]);
        $this->incoming($other, ['body' => 'Mensaje privado ajeno']);
        $source = $this->incoming($conversation, ['body' => '¿Qué horario tienen? Mi teléfono es +52 (55) 1234-5678. token=credential-to-omit sk-secretExample123.']);
        $conversation->messages()->create(['direction' => 'out', 'body' => 'Respuesta ya entregada', 'delivery_status' => 'delivered', 'sent_at' => now()->subMinute()]);
        $conversation->messages()->create(['direction' => 'out', 'body' => 'Respuesta fallida privada', 'delivery_status' => 'failed', 'sent_at' => now()]);
        $beforeCount = Message::count();

        $response = $this->actingAs($user)->postJson($this->draftUrl($conversation))->assertCreated()->assertJsonStructure(['draft_id', 'body']);
        $this->assertDatabaseHas('ai_reply_drafts', ['id' => $response->json('draft_id'), 'conversation_id' => $conversation->id, 'source_message_id' => $source->id, 'user_id' => $user->id, 'body' => $response->json('body'), 'model' => 'gpt-5.4-mini', 'used_at' => null]);
        $this->assertSame($beforeCount, Message::count());
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $payload = $request->data();
            $context = json_decode($payload['input'][0]['content'], true);
            $allText = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $this->assertSame(self::ENDPOINT, $request->url());
            $this->assertSame('gpt-5.4-mini', $payload['model']);
            $this->assertFalse($payload['store']);
            $this->assertArrayNotHasKey('tools', $payload);
            $this->assertArrayNotHasKey('previous_response_id', $payload);
            $this->assertSame('Farmasoma', $context['empresa']);
            $this->assertStringContainsString('Respuesta ya entregada', $allText);
            $this->assertStringContainsString('teléfono omitido', $allText);
            $this->assertStringContainsString('credencial omitida', $allText);
            foreach (['Empresa ajena', 'Secreto comercial ajeno', 'Mensaje privado ajeno', 'Contacto privado', '5215512345678', '1352206224650467', '525555550001', 'private@company.test', 'private-channel-token', 'credential-to-omit', 'sk-secretExample123', 'Respuesta fallida privada'] as $private) {
                $this->assertStringNotContainsString($private, $allText);
            }
            return true;
        });
    }

    public function test_history_is_bounded_and_latest_incoming_message_is_the_draft_source(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completed())]);
        $conversation = $this->conversation();
        for ($i = 0; $i < 25; $i++) {
            $source = $this->incoming($conversation, ['body' => "Consulta $i: ".str_repeat('Datos del mensaje. ', 200), 'sent_at' => now()->subMinutes(25 - $i)]);
        }
        $this->actingAs($this->user())->postJson($this->draftUrl($conversation))->assertCreated();
        $this->assertSame($source->id, AiReplyDraft::sole()->source_message_id);
        Http::assertSent(function ($request) {
            $history = json_decode($request['input'][0]['content'], true)['historial_de_conversacion'];
            $this->assertLessThanOrEqual(20, count($history));
            $this->assertLessThanOrEqual(12000, array_sum(array_map(fn ($message) => mb_strlen($message['text']), $history)));
            $this->assertStringContainsString('Consulta 24:', end($history)['text']);
            $this->assertStringNotContainsString('Consulta 0:', json_encode($history));
            return true;
        });
    }

    public static function unavailableStates(): array
    {
        return [['disabled', 409], ['paused', 409], ['missing key', 503], ['no incoming', 422]];
    }

    #[DataProvider('unavailableStates')]
    public function test_unavailable_agent_does_not_call_openai(string $state, int $status): void
    {
        Http::fake();
        $conversation = $this->conversation($state === 'paused' ? ['ai_paused' => true] : [], $state === 'disabled' ? ['ai_settings' => null] : []);
        if ($state !== 'no incoming') {
            $this->incoming($conversation);
        }
        if ($state === 'missing key') {
            config(['ai.api_key' => null]);
        }
        $this->actingAs($this->user())->postJson($this->draftUrl($conversation))->assertStatus($status)->assertJsonStructure(['message']);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertNothingSent();
    }

    public function test_viewers_other_assignees_and_inactive_companies_cannot_generate_or_control_agent(): void
    {
        Http::fake();
        $owner = $this->user('asesor');
        $conversation = $this->conversation(['assigned_to' => $owner->id]);
        $this->incoming($conversation);
        foreach ([$this->user('viewer'), $this->user('asesor')] as $denied) {
            $this->actingAs($denied)->postJson($this->draftUrl($conversation))->assertForbidden();
            $this->patchJson($this->controlUrl($conversation), ['action' => 'take'])->assertForbidden();
        }
        $conversation->company->update(['status' => 'inactive']);
        $this->actingAs($this->user())->postJson($this->draftUrl($conversation))->assertForbidden();
        $this->patchJson($this->controlUrl($conversation), ['action' => 'resume'])->assertForbidden();
        $this->assertSame($owner->id, $conversation->fresh()->assigned_to);
        Http::assertNothingSent();
    }

    public function test_advisor_can_take_unassigned_conversation_pause_and_resume_without_calling_ai(): void
    {
        Http::fake();
        $conversation = $this->conversation();
        $advisor = $this->user('asesor');
        $this->actingAs($advisor)->patchJson($this->controlUrl($conversation), ['action' => 'take'])->assertOk();
        $this->assertSame($advisor->id, $conversation->fresh()->assigned_to);
        $this->assertTrue($conversation->fresh()->ai_paused);
        $this->assertSame(1, $conversation->fresh()->ai_revision);
        $this->patchJson($this->controlUrl($conversation), ['action' => 'resume'])->assertOk();
        $this->assertFalse($conversation->fresh()->ai_paused);
        $this->patchJson($this->controlUrl($conversation), ['action' => 'pause'])->assertOk();
        $this->assertSame(3, $conversation->fresh()->ai_revision);
        $this->patchJson($this->controlUrl($conversation), ['action' => 'automatic'])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertNothingSent();
    }

    public static function racedChanges(): array
    {
        return [['pause'], ['pause then resume'], ['take'], ['new message'], ['settings'], ['user deactivated']];
    }

    #[DataProvider('racedChanges')]
    public function test_draft_is_discarded_when_control_or_context_changes_during_generation(string $change): void
    {
        $conversation = $this->conversation();
        $this->incoming($conversation);
        $user = $this->user();
        $this->actingAs($user);
        Http::fake([self::ENDPOINT => function () use ($conversation, $change, $user) {
            if ($change === 'pause' || $change === 'take') {
                $this->patchJson($this->controlUrl($conversation), ['action' => $change])->assertOk();
            } elseif ($change === 'pause then resume') {
                $this->patchJson($this->controlUrl($conversation), ['action' => 'pause'])->assertOk();
                $this->patchJson($this->controlUrl($conversation), ['action' => 'resume'])->assertOk();
            } elseif ($change === 'new message') {
                $this->incoming($conversation, ['body' => 'Otra consulta nueva', 'sent_at' => now()->addSecond()]);
            } elseif ($change === 'settings') {
                $this->patchJson(route('marketing.campaigns.agent.update', $conversation->campaign), $this->settings(['knowledge' => 'Nuevo horario']))->assertOk();
            } else {
                $user->update(['active' => false]);
            }
            return Http::response($this->completed());
        }]);
        $this->postJson($this->draftUrl($conversation))->assertStatus($change === 'user deactivated' ? 403 : 409);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertSentCount(1);
    }

    public static function unusableProviderResponses(): array
    {
        return [
            'incomplete' => [['status' => 'incomplete', 'output' => [], 'error' => 'private-provider-detail']],
            'legacy top level text only' => [['status' => 'completed', 'output' => [], 'output_text' => 'must not be used']],
            'refusal' => [['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'refusal', 'refusal' => 'private-provider-detail']]]]]],
            'malformed' => ['private-provider-detail'],
            'oversized' => [['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => str_repeat('a', 4001)]]]]]],
        ];
    }

    #[DataProvider('unusableProviderResponses')]
    public function test_incomplete_empty_or_malformed_provider_output_is_not_saved(mixed $payload): void
    {
        Http::fake([self::ENDPOINT => Http::response($payload)]);
        $conversation = $this->conversation();
        $this->incoming($conversation);
        $this->actingAs($this->user())->postJson($this->draftUrl($conversation))->assertStatus(502)->assertJsonStructure(['message'])->assertDontSee('private-provider-detail');
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertSentCount(1);
    }

    public static function providerErrors(): array
    {
        return [['unauthorized', 502], ['redirect', 502], ['timeout', 503]];
    }

    #[DataProvider('providerErrors')]
    public function test_provider_errors_are_sanitized_and_not_retried(string $failure, int $status): void
    {
        $attempts = 0;
        Http::fake([self::ENDPOINT => function () use ($failure, &$attempts) {
            $attempts++;
            if ($failure === 'timeout') {
                throw new ConnectionException('private-provider-detail sk-secret-value');
            }
            return Http::response(['error' => ['message' => 'private-provider-detail sk-secret-value']], $failure === 'redirect' ? 302 : 401, ['Location' => 'https://untrusted.example.test']);
        }]);
        $conversation = $this->conversation();
        $this->incoming($conversation);
        $this->actingAs($this->user())->postJson($this->draftUrl($conversation))->assertStatus($status)
            ->assertJsonStructure(['message'])->assertDontSee('private-provider-detail')->assertDontSee('sk-secret-value');
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertSame(1, $attempts);
        if ($failure !== 'timeout') {
            Http::assertSentCount(1);
        }
    }
}
