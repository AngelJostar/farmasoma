<?php

namespace Tests\Feature;

use App\Jobs\SendAutomaticConversationReply;
use App\Models\Activity;
use App\Models\AiReplyDraft;
use App\Models\AutomaticReplyRun;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AutomaticConversationReply;
use App\Services\WhatsAppSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutomaticConversationReplyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(19, 0));
        Http::preventStrayRequests();
        config(['ai.api_key' => 'sk-test-not-real', 'ai.model' => 'gpt-5.4-mini',
            'whatsapp.app_id' => 'app', 'whatsapp.app_secret' => 'test-secret', 'whatsapp.verify_token' => 'verify-token',
            'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654', 'whatsapp.company_key' => 'farmasoma',
            'whatsapp.default_campaign_key' => null, 'whatsapp.access_token' => 'test-token', 'whatsapp.api_version' => 'v26.0']);
    }

    private function conversation(array $changes = []): Conversation
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::firstOrCreate(['source_key' => 'farmasoma'], ['name' => 'Farmasoma', 'status' => 'active', 'ai_settings' => ['enabled' => true, 'knowledge' => 'Atendemos de lunes a viernes.', 'mode' => 'supervised']]);
        $campaign = Campaign::firstOrCreate(['company_id' => $company->id, 'name' => 'Campaña Prueba'], ['status' => 'active', 'ai_settings' => $company->ai_settings]);
        return Conversation::create(array_replace([
            'company_id' => $company->id, 'campaign_id' => $campaign->id, 'wa_id' => (string) random_int(525500000000, 525599999999),
            'phone_number_id' => '123456', 'channel' => 'whatsapp', 'contact_name' => 'Prueba',
            'ai_mode' => 'automatic', 'ai_paused' => false, 'ai_revision' => 1,
            'ai_activated_by' => $user->id, 'ai_after_message_id' => 0, 'ai_mode_changed_at' => now()->subMinute(),
        ], $changes));
    }

    private function receive(Conversation $conversation, string $body = '¿Qué horario tienen?', ?string $id = null, ?int $timestamp = null)
    {
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
            'messages' => [['id' => $id ?? 'wamid.'.Str::uuid(), 'from' => $conversation->wa_id, 'timestamp' => (string) ($timestamp ?? now()->timestamp), 'type' => 'text', 'text' => ['body' => $body]]],
        ]]]]]];
        $json = json_encode($payload);
        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'test-secret')], $json);
    }

    private function fakeSuccess(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response($this->completion()),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out.'.Str::uuid()]]]),
        ]);
    }

    private function completion(): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'Atendemos de lunes a viernes.']]]]];
    }

    private function processRun(AutomaticReplyRun $run): void
    {
        (new SendAutomaticConversationReply($run->id))->handle(app(AutomaticConversationReply::class));
    }

    public function test_webhook_only_queues_new_automatic_messages_and_duplicate_is_ignored(): void
    {
        Queue::fake();
        Http::fake();
        $conversation = $this->conversation();
        $this->receive($conversation, id: 'wamid.new')->assertOk()->assertJsonPath('received', 1);
        $this->receive($conversation, id: 'wamid.new')->assertOk()->assertJsonPath('duplicates', 1);
        $this->assertDatabaseCount('automatic_reply_runs', 1);
        Queue::assertPushed(SendAutomaticConversationReply::class, function ($job) {
            return $job->connection === 'database' && $job->queue === 'ai-replies' && $job->tries === 1 && $job->afterCommit === false;
        });
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertNothingSent();
    }

    public function test_supervised_off_company_disabled_and_old_messages_never_queue(): void
    {
        Queue::fake();
        Http::fake();
        foreach (['supervised', 'off'] as $mode) {
            $this->receive($this->conversation(['ai_mode' => $mode]))->assertOk();
        }
        $conversation = $this->conversation();
        $this->receive($conversation, timestamp: now()->subHours(2)->timestamp)->assertOk();
        $this->receive($conversation, timestamp: now()->addMinute()->timestamp)->assertOk();
        $conversation->campaign->update(['ai_settings' => ['enabled' => false]]);
        $this->receive($conversation)->assertOk();
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_job_generates_and_sends_once_with_automatic_author(): void
    {
        Queue::fake();
        $this->fakeSuccess();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $this->processRun($run);
        $this->processRun($run);
        $this->assertSame('sent', $run->fresh()->status);
        $this->assertDatabaseCount('ai_reply_drafts', 1);
        $this->assertNotNull(AiReplyDraft::first()->used_at);
        $this->assertSame(1, Message::where('direction', 'out')->count());
        $this->assertDatabaseHas('messages', ['direction' => 'out', 'author_type' => 'ai_automatic', 'body' => 'Atendemos de lunes a viernes.', 'request_id' => $run->request_id]);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/') && $request['to'] === $conversation->wa_id);
        Http::assertSentCount(2);
    }

    public function test_changed_control_permissions_or_settings_cancel_before_generation(): void
    {
        Queue::fake();
        Http::fake();
        foreach (['off', 'paused', 'revision', 'assigned', 'inactive', 'settings', 'expired'] as $change) {
            $conversation = $this->conversation();
            $this->receive($conversation)->assertOk();
            $run = AutomaticReplyRun::where('conversation_id', $conversation->id)->firstOrFail();
            match ($change) {
                'off' => $conversation->update(['ai_mode' => 'off']),
                'paused' => $conversation->update(['ai_paused' => true]),
                'revision' => $conversation->increment('ai_revision'),
                'assigned' => $conversation->update(['assigned_to' => User::factory()->create()->id]),
                'inactive' => User::whereKey($conversation->ai_activated_by)->update(['active' => false]),
                'settings' => $conversation->campaign->update(['ai_settings' => ['enabled' => true, 'knowledge' => 'Horario actualizado.']]),
                'expired' => Message::whereKey($run->source_message_id)->update(['sent_at' => now()->subHours(25)]),
            };
            $this->processRun($run);
            $this->assertSame('cancelled', $run->fresh()->status, $change);
        }
        Http::assertNothingSent();
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }

    public function test_mode_change_during_generation_prevents_send(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        Http::fake(function () use ($conversation) {
            $conversation->update(['ai_mode' => 'off', 'ai_paused' => true]);
            return Http::response($this->completion());
        });
        $run = AutomaticReplyRun::firstOrFail();
        $this->processRun($run);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame(0, Message::where('direction', 'out')->count());
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertSentCount(1);
    }

    public function test_newer_incoming_during_generation_supersedes_old_job(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $first = AutomaticReplyRun::firstOrFail();
        $arrived = false;
        Http::fake(function ($request) use ($conversation, &$arrived) {
            if (str_starts_with($request->url(), 'https://graph.facebook.com/')) {
                return Http::response(['messages' => [['id' => 'wamid.after-new-inbound']]]);
            }
            if (! $arrived) {
                $arrived = true;
                $this->receive($conversation, body: 'También quisiera información de contacto.')->assertOk();
            }
            return Http::response($this->completion());
        });
        $this->processRun($first);
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame(0, Message::where('direction', 'out')->count());
        $this->processRun(AutomaticReplyRun::latest('id')->firstOrFail());
        $this->assertSame(1, Message::where('direction', 'out')->count());
    }

    public function test_manual_send_during_generation_invalidates_automatic_send(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        Http::fake(function ($request) use ($conversation) {
            if (str_starts_with($request->url(), 'https://api.openai.com/')) {
                app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation, 'Respuesta humana', (string) Str::uuid());
                return Http::response($this->completion());
            }
            return Http::response(['messages' => [['id' => 'wamid.manual']]]);
        });
        $run = AutomaticReplyRun::firstOrFail();
        $this->processRun($run);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame(1, Message::where('direction', 'out')->count());
        $this->assertDatabaseHas('messages', ['author_type' => 'human', 'body' => 'Respuesta humana']);
        Http::assertSentCount(2);
    }

    public function test_ambiguous_send_is_not_retried_and_secrets_are_not_saved(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $graphCalls = 0;
        Http::fake(function ($request) use (&$graphCalls) {
            if (str_starts_with($request->url(), 'https://api.openai.com/')) {
                return Http::response($this->completion());
            }
            $graphCalls++;
            throw new ConnectionException('SECRET PROVIDER TOKEN');
        });
        $run = AutomaticReplyRun::firstOrFail();
        $this->processRun($run);
        $this->processRun($run);
        $this->assertSame(1, $graphCalls);
        $this->assertSame('unknown', $run->fresh()->status);
        $this->assertSame('transport_unknown', $run->fresh()->failure_code);
        $this->assertStringNotContainsString('SECRET', $run->fresh()->toJson());
        $this->assertSame(1, Message::where('direction', 'out')->count());
    }

    public function test_human_request_is_acknowledged_once_without_ai_and_stays_pending_for_a_person(): void
    {
        Queue::fake();
        config(['ai.api_key' => null]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.handoff-ack']]])]);
        $conversation = $this->conversation();
        $this->receive($conversation, 'Sí, quiero hablar con un asesor', 'wamid.handoff')->assertOk();
        $this->receive($conversation, 'Sí, quiero hablar con un asesor', 'wamid.handoff')->assertOk()->assertJsonPath('duplicates', 1);
        $source = Message::where('provider_id', 'wamid.handoff')->firstOrFail();
        $run = AutomaticReplyRun::firstOrFail();
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertSame(2, $conversation->fresh()->ai_revision);
        $this->assertSame('pending', data_get($source->metadata, 'handoff.status'));
        $this->assertSame($run->request_id, data_get($source->metadata, 'handoff.acknowledgement_request_id'));
        $this->assertSame(1, Activity::where('type', 'human_handoff_requested')->count());
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertNothingSent();
        $this->processRun($run);
        $this->processRun($run);
        $this->assertSame('sent', $run->fresh()->status);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertSame(1, Message::where('direction', 'out')->count());
        $this->assertDatabaseHas('messages', ['author_type' => 'system', 'body' => AutomaticConversationReply::HANDOFF_ACKNOWLEDGEMENT]);
        $this->assertSame($run->fresh()->message_id, data_get($source->fresh()->metadata, 'handoff.acknowledgement_message_id'));
        $this->assertSame('pending', data_get($source->fresh()->metadata, 'handoff.status'));
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->receive($conversation, '¿Me puedes confirmar?')->assertOk();
        $this->assertDatabaseCount('automatic_reply_runs', 1);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://api.openai.com/'));
    }

    public function test_mentioning_another_person_is_not_a_handoff(): void
    {
        Queue::fake();
        Http::fake();
        $conversation = $this->conversation();
        $this->receive($conversation, 'Quiero información de contacto para otra persona.')->assertOk();
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        $this->assertSame(0, Activity::where('type', 'human_handoff_requested')->count());
        Http::assertNothingSent();
    }

    public function test_contact_followup_before_worker_does_not_cancel_pending_handoff_acknowledgement(): void
    {
        Queue::fake();
        $this->fakeSuccess();
        $conversation = $this->conversation();
        $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $this->receive($conversation, '¿Siguen ahí?')->assertOk();
        $this->processRun($run);
        $this->assertSame('sent', $run->fresh()->status);
        $this->assertDatabaseCount('automatic_reply_runs', 1);
        Http::assertSentCount(1);
    }

    public function test_handoff_acknowledgement_respects_changed_control_permissions_and_delivery_context(): void
    {
        Queue::fake();
        Http::fake();
        foreach (['automatic', 'off', 'paused', 'revision', 'assigned', 'inactive', 'actor', 'settings', 'disabled', 'company', 'channel', 'phone', 'expired', 'taken', 'marker', 'answered'] as $change) {
            $conversation = $this->conversation();
            $conversation->company->update(['status' => 'active']);
            $conversation->campaign->update(['ai_settings' => ['enabled' => true, 'mode' => 'supervised']]);
            $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
            $run = AutomaticReplyRun::where('conversation_id', $conversation->id)->firstOrFail();
            $source = Message::findOrFail($run->source_message_id);
            $conversation->refresh();
            match ($change) {
                'automatic' => $conversation->update(['ai_mode' => 'automatic']),
                'off' => $conversation->update(['ai_mode' => 'off']),
                'paused' => $conversation->update(['ai_paused' => true]),
                'revision' => $conversation->increment('ai_revision'),
                'assigned' => $conversation->update(['assigned_to' => User::factory()->create()->id]),
                'inactive' => User::whereKey($conversation->ai_activated_by)->update(['active' => false]),
                'actor' => $conversation->update(['ai_activated_by' => User::factory()->create(['role' => 'admin', 'active' => true])->id]),
                'settings' => $conversation->campaign->update(['ai_settings' => ['enabled' => true, 'knowledge' => 'Cambió la información.']]),
                'disabled' => $conversation->campaign->update(['ai_settings' => ['enabled' => false]]),
                'company' => $conversation->company->update(['status' => 'inactive']),
                'channel' => $conversation->update(['channel' => 'email']),
                'phone' => $conversation->update(['phone_number_id' => '999999']),
                'expired' => $source->update(['sent_at' => now()->subHours(25)]),
                'taken' => $source->update(['metadata' => array_replace_recursive($source->metadata, ['handoff' => ['status' => 'taken']])]),
                'marker' => $source->update(['metadata' => array_replace_recursive($source->metadata, ['handoff' => ['acknowledgement_request_id' => (string) Str::uuid()]])]),
                'answered' => $conversation->messages()->create(['direction' => 'out', 'type' => 'text', 'author_type' => 'human', 'body' => 'Ya te atiendo.', 'delivery_status' => 'sent']),
            };
            $this->processRun($run);
            $this->assertSame('cancelled', $run->fresh()->status, $change);
        }
        Http::assertNothingSent();
        $this->assertSame(0, Message::where('author_type', 'system')->count());
    }

    public function test_sender_rechecks_handoff_and_only_accepts_its_fixed_acknowledgement(): void
    {
        Queue::fake();
        Http::fake();
        foreach (['body', 'control'] as $change) {
            $conversation = $this->conversation();
            $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
            $run = AutomaticReplyRun::where('conversation_id', $conversation->id)->firstOrFail();
            $run->update(['status' => 'processing']);
            if ($change === 'control') {
                $conversation->increment('ai_revision');
            }
            try {
                app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation,
                    $change === 'body' ? 'Un asesor ya está atendiendo.' : AutomaticConversationReply::HANDOFF_ACKNOWLEDGEMENT,
                    $run->request_id, null, $run);
                $this->fail('Changed handoff must be rejected.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
        }
        Http::assertNothingSent();
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }

    public function test_handoff_ambiguous_send_is_not_retried_and_manual_overlap_is_blocked(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $calls = 0;
        $blocked = false;
        Http::fake(function () use ($conversation, &$calls, &$blocked) {
            $calls++;
            try {
                app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation, 'Respuesta humana concurrente', (string) Str::uuid());
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $blocked = $exception->getStatusCode() === 409;
            }
            throw new ConnectionException('SECRET PROVIDER TOKEN');
        });
        $this->processRun($run);
        $this->processRun($run);
        $this->assertTrue($blocked);
        $this->assertSame(1, $calls);
        $this->assertSame('unknown', $run->fresh()->status);
        $this->assertSame('transport_unknown', $run->fresh()->failure_code);
        $this->assertSame('pending', data_get(Message::findOrFail($run->source_message_id)->metadata, 'handoff.status'));
        $this->assertSame(1, Message::where('direction', 'out')->count());
        $this->assertStringNotContainsString('SECRET', $run->fresh()->toJson());
        $this->assertDatabaseCount('ai_reply_drafts', 0);
    }

    public function test_failed_handoff_ack_is_not_retried_and_remains_pending_for_human_attention(): void
    {
        Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190]], 401)]);
        $conversation = $this->conversation();
        $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $this->processRun($run);
        $this->processRun($run);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('meta_190', $run->fresh()->failure_code);
        $this->assertSame('pending', data_get(Message::findOrFail($run->source_message_id)->metadata, 'handoff.status'));
        Http::assertSentCount(1);
    }

    public function test_ordinary_automatic_run_cannot_send_without_its_generated_draft(): void
    {
        Queue::fake();
        Http::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $run->update(['status' => 'processing']);
        try {
            app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation,
                'Texto sin borrador', $run->request_id, null, $run);
            $this->fail('Ordinary automatic sends require a generated draft.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        Http::assertNothingSent();
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }

    public function test_handoff_without_queue_configuration_still_records_the_pending_request(): void
    {
        Queue::fake();
        Http::fake();
        config(['queue.connections.database.connection' => 'separate-database']);
        $conversation = $this->conversation();
        $this->receive($conversation, 'Quiero hablar con un asesor')->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $this->assertSame('cancelled', $run->status);
        $this->assertSame('queue_config_invalid', $run->failure_code);
        $this->assertSame('pending', data_get(Message::findOrFail($run->source_message_id)->metadata, 'handoff.status'));
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_handoff_request_activity_and_queue_roll_back_with_inbound_transaction(): void
    {
        Http::fake();
        config(['queue.connections.database.connection' => 'sqlite', 'queue.connections.database.after_commit' => false]);
        $conversation = $this->conversation();
        try {
            DB::transaction(function () use ($conversation) {
                $source = $conversation->messages()->create(['provider_id' => 'wamid.rollback-handoff', 'direction' => 'in', 'type' => 'text', 'body' => 'Quiero hablar con un asesor', 'sent_at' => now(), 'received_at' => now()]);
                app(AutomaticConversationReply::class)->enqueue($source, $conversation, $conversation->company);
                $this->assertDatabaseCount('automatic_reply_runs', 1);
                $this->assertDatabaseCount('jobs', 1);
                $this->assertSame(1, Activity::where('type', 'human_handoff_requested')->count());
                throw new \RuntimeException('rollback-handoff');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback-handoff', $exception->getMessage());
        }
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame(0, Activity::where('type', 'human_handoff_requested')->count());
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        $this->assertSame(1, $conversation->fresh()->ai_revision);
        Http::assertNothingSent();
    }

    public function test_database_job_and_run_roll_back_together(): void
    {
        Http::fake();
        config(['queue.connections.database.connection' => 'sqlite', 'queue.connections.database.after_commit' => false]);
        $conversation = $this->conversation();
        try {
            DB::transaction(function () use ($conversation) {
                $source = $conversation->messages()->create(['provider_id' => 'wamid.rollback', 'direction' => 'in', 'type' => 'text', 'body' => 'Hola', 'sent_at' => now(), 'received_at' => now()]);
                app(AutomaticConversationReply::class)->enqueue($source, $conversation, $conversation->company);
                $this->assertDatabaseCount('automatic_reply_runs', 1);
                $this->assertDatabaseCount('jobs', 1);
                throw new \RuntimeException('rollback-test');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback-test', $exception->getMessage());
        }
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_interrupted_processing_run_is_never_replayed(): void
    {
        Queue::fake();
        Http::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $run->update(['status' => 'processing']);
        $this->processRun($run);
        Http::assertNothingSent();
        $this->assertSame('processing', $run->fresh()->status);
    }

    public function test_sender_rechecks_automatic_control_after_draft_creation(): void
    {
        Queue::fake();
        Http::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $run = AutomaticReplyRun::firstOrFail();
        $draft = AiReplyDraft::create(['conversation_id' => $conversation->id, 'user_id' => $conversation->ai_activated_by, 'source_message_id' => $run->source_message_id, 'body' => 'Borrador', 'model' => 'test']);
        $run->update(['status' => 'processing', 'draft_id' => $draft->id]);
        $conversation->update(['ai_mode' => 'supervised']);
        try {
            app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation, $draft->body, $run->request_id, $draft->id, $run);
            $this->fail('Stale automatic send should be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        Http::assertNothingSent();
        $this->assertNull($draft->fresh()->used_at);
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }
    public function test_distinct_queue_connection_cannot_publish_an_uncommitted_run(): void
    {
        Queue::fake();
        Http::fake();
        config(['queue.connections.database.connection' => 'separate-database']);
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $this->assertDatabaseHas('automatic_reply_runs', ['status' => 'cancelled', 'failure_code' => 'queue_config_invalid']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_manual_send_is_blocked_when_automatic_has_already_reserved_transmission(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $this->receive($conversation)->assertOk();
        $manualWasBlocked = false;
        Http::fake(function ($request) use ($conversation, &$manualWasBlocked) {
            if (str_starts_with($request->url(), 'https://api.openai.com/')) {
                return Http::response($this->completion());
            }
            try {
                app(WhatsAppSender::class)->send(User::findOrFail($conversation->ai_activated_by), $conversation, 'Manual concurrente', (string) Str::uuid());
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $manualWasBlocked = $exception->getStatusCode() === 409;
            }
            return Http::response(['messages' => [['id' => 'wamid.auto-reserved']]]);
        });
        $this->processRun(AutomaticReplyRun::firstOrFail());
        $this->assertTrue($manualWasBlocked);
        $this->assertSame(1, Message::where('direction', 'out')->count());
        $this->assertDatabaseHas('messages', ['author_type' => 'ai_automatic', 'delivery_status' => 'sent']);
        Http::assertSentCount(2);
    }

}
