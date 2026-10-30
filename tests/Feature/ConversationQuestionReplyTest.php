<?php

namespace Tests\Feature;

use App\Jobs\SendAutomaticConversationReply;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConversationQuestionReplyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(15, 0));
        Http::preventStrayRequests();
        Queue::fake();
        config(['ai.api_key' => 'test', 'whatsapp.app_id' => 'app', 'whatsapp.app_secret' => 'secret',
            'whatsapp.verify_token' => 'verify', 'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'farmasoma', 'whatsapp.default_campaign_key' => null,
            'whatsapp.access_token' => 'test', 'whatsapp.api_version' => 'v26.0']);
    }

    private function setupConversation(string $mode = 'automatic'): Conversation
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::create(['source_key' => 'farmasoma', 'name' => 'Farmasoma', 'status' => 'active', 'ai_settings' => ['enabled' => false]]);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Prueba', 'status' => 'active', 'ai_settings' => [
            'enabled' => true, 'attention_mode' => 'automatic', 'attention_activated_by' => $user->id,
            'attention_mode_changed_at' => now()->subHour()->toIso8601String(),
        ]]);
        return Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'wa_id' => '525512345678',
            'phone_number_id' => '123456', 'channel' => 'whatsapp', 'ai_mode' => $mode, 'ai_paused' => $mode === 'off',
            'ai_revision' => 1, 'ai_activated_by' => $user->id, 'ai_after_message_id' => 0, 'ai_mode_changed_at' => now()->subHour()]);
    }

    private function outgoing(Conversation $conversation, string $action, array $fields = []): Message
    {
        return $conversation->messages()->create(['campaign_id' => $conversation->campaign_id, 'direction' => 'out',
            'type' => 'interactive', 'body' => '¿Cómo seguimos?', 'delivery_status' => 'delivered',
            'provider_id' => 'wamid.outgoing', 'sent_at' => now()->subMinute(),
            'metadata' => ['interactive' => ['question_id' => 'ayuda', 'body' => '¿Cómo seguimos?',
                'buttons' => [array_replace(['id' => 'elegir', 'title' => 'Mi selección', 'action' => $action], $fields)]]]]);
    }

    private function receive(Conversation $conversation, Message $outgoing, string $context = 'wamid.outgoing', string $id = 'wamid.reply', array $eventFields = [])
    {
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
            'messages' => [['id' => $id, 'from' => $conversation->wa_id, 'timestamp' => (string) now()->timestamp,
                'context' => ['id' => $context], 'type' => 'interactive', 'interactive' => ['type' => 'button_reply',
                    'button_reply' => array_replace(['id' => 'fmq:'.$outgoing->id.':elegir', 'title' => 'Texto del evento'], $eventFields)]]],
        ]]]]]];
        $json = json_encode($payload);
        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'secret')], $json);
    }

    public function test_verified_selection_uses_saved_title_and_campaign_then_continues_automatically(): void
    {
        $conversation = $this->setupConversation();
        $outgoing = $this->outgoing($conversation, 'continue');
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('received', 1);
        $source = Message::where('provider_id', 'wamid.reply')->firstOrFail();
        $this->assertSame('Mi selección', $source->body);
        $this->assertSame($conversation->campaign_id, $source->campaign_id);
        $this->assertSame('continue', data_get($source->metadata, 'question_reply.action'));
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertNothingSent();
    }

    public function test_stop_persists_opt_out_and_never_queues_a_reply_or_duplicate_action(): void
    {
        $conversation = $this->setupConversation();
        $outgoing = $this->outgoing($conversation, 'stop');
        $this->receive($conversation, $outgoing)->assertOk();
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('duplicates', 1);
        $current = $conversation->fresh();
        $this->assertNotNull($current->marketing_opted_out_at);
        $this->assertSame('off', $current->aiMode());
        $this->assertSame(1, Activity::where('type', 'commercial_followup_stopped')->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_automatic_handoff_uses_verified_action_even_when_title_does_not_say_advisor(): void
    {
        $conversation = $this->setupConversation();
        $this->receive($conversation, $this->outgoing($conversation, 'handoff'))->assertOk();
        $source = Message::where('provider_id', 'wamid.reply')->firstOrFail();
        $this->assertSame('pending', data_get($source->metadata, 'handoff.status'));
        $this->assertSame('supervised', $conversation->fresh()->aiMode());
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
    }

    public function test_handoff_with_ai_off_records_request_without_sending(): void
    {
        $conversation = $this->setupConversation('off');
        $this->receive($conversation, $this->outgoing($conversation, 'handoff'))->assertOk();
        $this->assertNotNull($conversation->fresh()->pendingHumanRequest);
        $this->assertSame('off', $conversation->fresh()->aiMode());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_unmatched_context_cannot_trigger_an_action(): void
    {
        $conversation = $this->setupConversation('supervised');
        $this->receive($conversation, $this->outgoing($conversation, 'stop'), 'wamid.other')->assertOk();
        $source = Message::where('provider_id', 'wamid.reply')->firstOrFail();
        $this->assertNull(data_get($source->metadata, 'question_reply'));
        $this->assertNull($conversation->fresh()->marketing_opted_out_at);
        $this->assertSame('supervised', $conversation->fresh()->aiMode());
    }

    public function test_question_from_another_campaign_cannot_change_the_conversation(): void
    {
        $conversation = $this->setupConversation('supervised');
        $outgoing = $this->outgoing($conversation, 'stop');
        $other = Campaign::create(['company_id' => $conversation->company_id, 'name' => 'Otra']);
        $outgoing->update(['campaign_id' => $other->id]);
        $this->receive($conversation, $outgoing)->assertOk();
        $this->assertNull($conversation->fresh()->marketing_opted_out_at);
        $this->assertNull(data_get(Message::where('provider_id', 'wamid.reply')->first()->metadata, 'question_reply'));
    }

    public function test_resource_selection_uses_server_snapshot_and_ignores_webhook_resource_fields(): void
    {
        $conversation = $this->setupConversation();
        $outgoing = $this->outgoing($conversation, 'send_resource', ['resource_id' => 321, 'caption' => 'Te comparto el flyer.']);
        $this->receive($conversation, $outgoing, eventFields: ['resource_id' => 999, 'caption' => 'Texto manipulado', 'path' => '../private.txt'])->assertOk();
        $source = Message::where('provider_id', 'wamid.reply')->firstOrFail();
        $this->assertSame([
            'question_id' => 'ayuda', 'button_id' => 'elegir', 'title' => 'Mi selección', 'action' => 'send_resource',
            'outgoing_message_id' => $outgoing->id, 'resource_id' => 321, 'caption' => 'Te comparto el flyer.',
        ], data_get($source->metadata, 'question_reply'));
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('duplicates', 1);
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertNothingSent();
    }

    public static function invalidResourceSnapshots(): array
    {
        return [
            'missing id' => [['caption' => 'Texto']],
            'nonpositive id' => [['resource_id' => 0, 'caption' => 'Texto']],
            'string id' => [['resource_id' => '321', 'caption' => 'Texto']],
            'missing caption' => [['resource_id' => 321]],
            'blank caption' => [['resource_id' => 321, 'caption' => '   ']],
            'long caption' => [['resource_id' => 321, 'caption' => str_repeat('é', 1025)]],
        ];
    }

    #[DataProvider('invalidResourceSnapshots')]
    public function test_invalid_resource_snapshot_cannot_become_a_verified_action(array $fields): void
    {
        $conversation = $this->setupConversation('supervised');
        $this->receive($conversation, $this->outgoing($conversation, 'send_resource', $fields))->assertOk();
        $this->assertNull(data_get(Message::where('provider_id', 'wamid.reply')->firstOrFail()->metadata, 'question_reply'));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_resource_selection_with_wrong_context_stays_unverified(): void
    {
        $conversation = $this->setupConversation('supervised');
        $outgoing = $this->outgoing($conversation, 'send_resource', ['resource_id' => 321, 'caption' => 'Archivo aprobado.']);
        $this->receive($conversation, $outgoing, 'wamid.unrelated')->assertOk();
        $this->assertNull(data_get(Message::where('provider_id', 'wamid.reply')->firstOrFail()->metadata, 'question_reply'));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }
}
