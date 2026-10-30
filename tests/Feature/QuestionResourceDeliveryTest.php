<?php

namespace Tests\Feature;

use App\Jobs\SendAutomaticConversationReply;
use App\Models\AiReplyDraft;
use App\Models\AutomaticReplyRun;
use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AutomaticConversationReply;
use App\Support\ConversationQuestions;
use App\Support\ConversationResources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuestionResourceDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private const CAPTION = "Aquí tienes la presentación solicitada.\nPodemos ayudarte a resolver tus dudas.";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(12, 0));
        Storage::fake('local');
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'ai.api_key' => '',
            'whatsapp.app_id' => 'test-app', 'whatsapp.app_secret' => 'test-resource-secret',
            'whatsapp.verify_token' => 'test-verify', 'whatsapp.phone_number_id' => '123456',
            'whatsapp.waba_id' => '987654', 'whatsapp.company_key' => 'question-resource-tests',
            'whatsapp.default_campaign_key' => null, 'whatsapp.access_token' => 'fake-test-token',
            'whatsapp.api_version' => 'v26.0',
            'queue.connections.database.driver' => 'database',
            'queue.connections.database.connection' => null,
        ]);
    }

    public function test_signed_button_reply_delivers_the_exact_resource_and_caption_without_openai_credentials(): void
    {
        [, $conversation, , $resource, $outgoing] = $this->fixture();
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('received', 1);
        $source = Message::where('provider_id', 'wamid.resource-selection')->firstOrFail();
        $this->assertSame('send_resource', data_get($source->metadata, 'question_reply.action'));
        $this->assertSame($resource->id, data_get($source->metadata, 'question_reply.resource_id'));
        $this->assertSame(self::CAPTION, data_get($source->metadata, 'question_reply.caption'));
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertNothingSent();

        $this->fakeDelivery();
        $run = AutomaticReplyRun::sole();
        app(AutomaticConversationReply::class)->process($run->id);

        $run->refresh();
        $this->assertSame('sent', $run->status);
        $this->assertNull($run->failure_code);
        $message = Message::findOrFail($run->message_id);
        $draft = AiReplyDraft::findOrFail($run->draft_id);
        $this->assertSame('configured-resource', $draft->model);
        $this->assertSame(self::CAPTION, $draft->body);
        $this->assertNull($draft->interactive);
        $this->assertSame(ConversationResources::payload($resource), $draft->attachment);
        $this->assertSame('ai_automatic', $message->author_type);
        $this->assertSame($source->id, data_get($message->metadata, 'resource_reply_source_message_id'));
        $this->assertDeliveredFile($message, $resource);
    }

    public function test_repeated_webhook_and_automatic_job_do_not_upload_or_send_the_file_twice(): void
    {
        [, $conversation, , , $outgoing] = $this->fixture();
        $this->receive($conversation, $outgoing)->assertOk();
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('duplicates', 1);
        $this->fakeDelivery();
        $run = AutomaticReplyRun::sole();
        app(AutomaticConversationReply::class)->process($run->id);
        app(AutomaticConversationReply::class)->process($run->id);
        $this->receive($conversation, $outgoing)->assertOk()->assertJsonPath('duplicates', 1);

        $this->assertSame('sent', $run->fresh()->status);
        $this->assertDatabaseCount('automatic_reply_runs', 1);
        $this->assertDatabaseCount('ai_reply_drafts', 1);
        $this->assertSame(1, $conversation->messages()->where('direction', 'in')->count());
        $this->assertSame(1, $conversation->messages()->where('type', 'document')->count());
        Queue::assertPushed(SendAutomaticConversationReply::class, 1);
        Http::assertSentCount(2);
        $this->assertNoOpenAiRequests();
    }

    public function test_supervised_selection_prepares_a_draft_without_http_and_only_manual_approval_sends(): void
    {
        [, $conversation, , $resource, $outgoing] = $this->fixture('supervised');
        $this->receive($conversation, $outgoing)->assertOk();
        Queue::assertNothingPushed();
        $response = $this->postJson(route('marketing.conversations.ai-draft', $conversation))
            ->assertCreated()->assertJsonPath('body', self::CAPTION)
            ->assertJsonPath('attachment.resource_id', $resource->id)->assertJsonPath('interactive', null);
        $draft = AiReplyDraft::findOrFail($response->json('draft_id'));
        $this->assertSame('configured-resource', $draft->model);
        $this->assertNull($draft->used_at);
        $this->assertSame(1, $conversation->messages()->where('direction', 'out')->count());
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        Http::assertNothingSent();

        $this->fakeDelivery();
        $sent = $this->approve($conversation, $draft)->assertOk()->assertJsonPath('delivery_status', 'sent');
        $message = Message::findOrFail($sent->json('message_id'));
        $this->assertSame('ai_assisted', $message->author_type);
        $this->assertNotNull($draft->fresh()->used_at);
        $this->assertDeliveredFile($message, $resource);
    }

    public function test_off_mode_keeps_the_button_reply_without_a_queue_or_draft_or_send(): void
    {
        [, $conversation, , , $outgoing] = $this->fixture('off');
        $this->receive($conversation, $outgoing)->assertOk();
        $source = Message::where('provider_id', 'wamid.resource-selection')->firstOrFail();
        $this->assertSame('send_resource', data_get($source->metadata, 'question_reply.action'));
        $this->postJson(route('marketing.conversations.ai-draft', $conversation))->assertStatus(409);
        $this->assertSame('off', $conversation->fresh()->aiMode());
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertSame(1, $conversation->messages()->where('direction', 'out')->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public static function invalidResources(): array
    {
        return [
            'archived' => ['archived'], 'disabled' => ['disabled'],
            'other campaign' => ['other-campaign'], 'automatic delivery withdrawn' => ['not-approved'],
            'condition removed' => ['empty-condition'], 'file missing' => ['missing-file'],
        ];
    }

    #[DataProvider('invalidResources')]
    public function test_resource_that_is_no_longer_eligible_cancels_automatic_delivery_without_a_draft(string $change): void
    {
        [, $conversation, $campaign, $resource, $outgoing] = $this->fixture();
        $this->receive($conversation, $outgoing)->assertOk();
        $this->invalidateResource($resource, $campaign, $change);
        $run = AutomaticReplyRun::sole();
        app(AutomaticConversationReply::class)->process($run->id);

        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertNull($run->fresh()->message_id);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertSame(1, $conversation->messages()->where('direction', 'out')->count());
        Http::assertNothingSent();
    }

    public static function changedQuestions(): array
    {
        return [
            'disabled question' => ['disabled'], 'edited caption' => ['caption'],
            'different resource' => ['resource'], 'changed action' => ['action'],
        ];
    }

    #[DataProvider('changedQuestions')]
    public function test_a_reply_to_an_old_question_cannot_prepare_a_draft_after_its_button_changes(string $change): void
    {
        [, $conversation, $campaign, , $outgoing] = $this->fixture('supervised');
        $this->receive($conversation, $outgoing)->assertOk();
        $this->changeQuestion($campaign, $change);

        $this->postJson(route('marketing.conversations.ai-draft', $conversation))->assertStatus(409);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertSame(1, $conversation->messages()->where('direction', 'out')->count());
        Http::assertNothingSent();
    }

    #[DataProvider('invalidResources')]
    public function test_resource_is_revalidated_between_draft_creation_and_manual_approval(string $change): void
    {
        [, $conversation, $campaign, $resource, $outgoing] = $this->fixture('supervised');
        $this->receive($conversation, $outgoing)->assertOk();
        $draft = $this->prepare($conversation);
        $this->invalidateResource($resource, $campaign, $change);

        $this->approve($conversation, $draft)->assertStatus(409);
        $this->assertNull($draft->fresh()->used_at);
        $this->assertSame(1, $conversation->messages()->where('direction', 'out')->count());
        Http::assertNothingSent();
    }

    public static function uploadChanges(): array
    {
        return [
            'disabled during upload' => ['disabled'], 'archived during upload' => ['archived'],
            'moved during upload' => ['other-campaign'], 'file changed during upload' => ['tampered-file'],
        ];
    }

    #[DataProvider('uploadChanges')]
    public function test_resource_changes_during_upload_prevent_the_whatsapp_message_and_job_retries(string $change): void
    {
        [, $conversation, $campaign, $resource, $outgoing] = $this->fixture();
        $this->receive($conversation, $outgoing)->assertOk();
        Http::fake(['graph.facebook.com/*/media' => function () use ($resource, $campaign, $change) {
            $this->invalidateResource($resource, $campaign, $change);
            return Http::response(['id' => '98765']);
        }]);
        $run = AutomaticReplyRun::sole();
        app(AutomaticConversationReply::class)->process($run->id);
        app(AutomaticConversationReply::class)->process($run->id);

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('attachment_context_changed', $run->fresh()->failure_code);
        $message = Message::findOrFail($run->fresh()->message_id);
        $this->assertNull($message->provider_id);
        $this->assertSame(1, $conversation->messages()->where('type', 'document')->count());
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
        $this->assertNoOpenAiRequests();
    }

    public function test_question_changed_while_uploading_cancels_manual_delivery(): void
    {
        [, $conversation, $campaign, , $outgoing] = $this->fixture('supervised');
        $this->receive($conversation, $outgoing)->assertOk();
        $draft = $this->prepare($conversation);
        Http::fake(['graph.facebook.com/*/media' => function () use ($campaign) {
            $this->changeQuestion($campaign, 'caption');
            return Http::response(['id' => '98765']);
        }]);

        $response = $this->approve($conversation, $draft)->assertUnprocessable()
            ->assertJsonPath('delivery_status', 'failed');
        $message = Message::findOrFail($response->json('message_id'));
        $this->assertSame('attachment_context_changed', $message->failure_code);
        $this->assertNull($message->provider_id);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
        $this->assertNoOpenAiRequests();
    }

    public function test_multiple_drafts_for_one_selection_can_deliver_only_one_file_even_with_new_request_ids(): void
    {
        [, $conversation, , , $outgoing] = $this->fixture('supervised');
        $this->receive($conversation, $outgoing)->assertOk();
        $first = $this->prepare($conversation);
        $second = $this->prepare($conversation);
        $this->fakeDelivery();
        $requestId = (string) Str::uuid();

        $sent = $this->approve($conversation, $first, $requestId)->assertOk();
        $this->approve($conversation, $first, $requestId)->assertOk()
            ->assertJsonPath('message_id', $sent->json('message_id'));
        $this->approve($conversation, $second)->assertStatus(409);
        $this->postJson(route('marketing.conversations.ai-draft', $conversation))->assertStatus(409);

        $this->assertNull($second->fresh()->used_at);
        $this->assertSame(1, $conversation->messages()->where('type', 'document')->count());
        $this->assertDatabaseCount('ai_reply_drafts', 2);
        Http::assertSentCount(2);
        $this->assertNoOpenAiRequests();
    }

    public static function inactiveOfferCampaigns(): array
    {
        return [['ended'], ['paused'], ['draft']];
    }

    #[DataProvider('inactiveOfferCampaigns')]
    public function test_inactive_campaign_rejects_manual_file_offers_but_allows_other_buttons_and_human_text(string $status): void
    {
        [, $conversation, $campaign, $resource] = $this->fixture('off');
        $campaign->update(['status' => $status]);
        $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'provider_id' => 'wamid.manual-question-source', 'type' => 'text', 'body' => 'Hola', 'sent_at' => now()]);
        $this->assertArrayHasKey($resource->id, ConversationResources::eligible($conversation->fresh()));
        Http::fake(['graph.facebook.com/*/messages' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.manual-options']]])
            ->push(['messages' => [['id' => 'wamid.manual-text']]])]);
        $question = $campaign->ai_settings['questions'][0];
        $this->postJson(route('marketing.conversations.reply', $conversation), [
            'body' => $question['body'], 'question_id' => $question['id'], 'request_id' => (string) Str::uuid(),
        ])->assertStatus(409)->assertJsonPath('message', 'La campaña no está activa. No puedes ofrecer botones de envío de archivos; puedes continuar la atención manualmente.');
        Http::assertNothingSent();
        $this->assertDatabaseCount('messages', 2);

        $question['buttons'] = [
            ['id' => 'continuar', 'title' => 'Continuar', 'action' => 'continue'],
            ['id' => 'asesor', 'title' => 'Hablar con asesor', 'action' => 'handoff'],
            ['id' => 'detener', 'title' => 'No me interesa', 'action' => 'stop'],
        ];
        $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['questions' => [$question]])]);
        $this->postJson(route('marketing.conversations.reply', $conversation), [
            'body' => $question['body'], 'question_id' => $question['id'], 'request_id' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('delivery_status', 'sent');
        $this->postJson(route('marketing.conversations.reply', $conversation), [
            'body' => 'Te atiendo personalmente.', 'request_id' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('delivery_status', 'sent');
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertSentCount(2);
        $this->assertNoOpenAiRequests();
    }

    private function fixture(string $mode = 'automatic'): array
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::create(['source_key' => 'question-resource-tests', 'name' => 'Empresa de prueba', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Campaña de prueba', 'status' => 'active']);
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, self::PDF);
        $resource = CampaignResource::create([
            'campaign_id' => $campaign->id, 'created_by' => $user->id, 'request_id' => (string) Str::uuid(),
            'name' => 'Presentación de prueba', 'description' => 'Documento de prueba',
            'enabled' => true, 'auto_send' => true, 'send_condition' => 'Cuando el contacto seleccione recibir la presentación.',
            'original_name' => 'presentacion.pdf', 'mime_type' => 'application/pdf', 'size' => strlen(self::PDF),
            'path' => $path, 'checksum' => hash('sha256', self::PDF),
        ]);
        $question = [
            'id' => 'presentacion', 'name' => 'Ofrecer presentación', 'body' => '¿Te compartimos la presentación?',
            'enabled' => true, 'trigger' => 'ai', 'condition' => 'Cuando el contacto pida conocer la solución.',
            'buttons' => [['id' => 'recibir', 'title' => 'Recibir archivo', 'action' => 'send_resource',
                'resource_id' => $resource->id, 'caption' => self::CAPTION]],
        ];
        $campaign->update(['ai_settings' => [
            'enabled' => true, 'name' => 'Asistente de prueba', 'attention_mode' => 'per_conversation',
            'instructions' => 'Atiende las consultas de esta campaña.', 'knowledge' => 'Presentación de prueba.',
            'questions' => [$question],
        ]]);
        $conversation = Conversation::create([
            'company_id' => $company->id, 'campaign_id' => $campaign->id,
            'wa_id' => '525512345678', 'phone_number_id' => '123456', 'channel' => 'whatsapp',
            'ai_mode' => $mode, 'ai_paused' => $mode === 'off', 'ai_activated_by' => $user->id,
            'ai_revision' => 1, 'ai_after_message_id' => 0, 'ai_mode_changed_at' => now()->subHour(),
        ]);
        $outgoing = $conversation->messages()->create([
            'campaign_id' => $campaign->id, 'direction' => 'out', 'type' => 'interactive',
            'body' => $question['body'], 'provider_id' => 'wamid.resource-question',
            'delivery_status' => 'delivered', 'sent_at' => now()->subMinute(),
            'metadata' => ['interactive' => ConversationQuestions::payload($question)],
        ]);
        $this->actingAs($user);
        return [$user, $conversation, $campaign, $resource, $outgoing];
    }

    private function receive(Conversation $conversation, Message $outgoing): TestResponse
    {
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
                'messages' => [[
                    'id' => 'wamid.resource-selection', 'from' => $conversation->wa_id,
                    'timestamp' => (string) now()->timestamp, 'context' => ['id' => $outgoing->provider_id],
                    'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => [
                        'id' => 'fmq:'.$outgoing->id.':recibir', 'title' => 'Texto recibido sin autoridad',
                    ]],
                ]],
            ]]],
        ]]];
        $json = json_encode($payload);
        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'test-resource-secret'),
        ], $json);
    }

    private function prepare(Conversation $conversation): AiReplyDraft
    {
        $response = $this->postJson(route('marketing.conversations.ai-draft', $conversation))->assertCreated();
        return AiReplyDraft::findOrFail($response->json('draft_id'));
    }

    private function approve(Conversation $conversation, AiReplyDraft $draft, ?string $requestId = null): TestResponse
    {
        return $this->postJson(route('marketing.conversations.reply', $conversation), [
            'body' => $draft->body, 'draft_id' => $draft->id, 'request_id' => $requestId ?? (string) Str::uuid(),
        ]);
    }

    private function fakeDelivery(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => '98765']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.resource-delivered']]]),
        ]);
    }

    private function assertDeliveredFile(Message $message, CampaignResource $resource): void
    {
        $this->assertSame('sent', $message->delivery_status);
        $this->assertSame('document', $message->type);
        $this->assertSame(self::CAPTION, $message->body);
        $this->assertSame(ConversationResources::payload($resource), data_get($message->metadata, 'attachment'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/media')
            && $request->hasFile('file', self::PDF, 'presentacion.pdf'));
        Http::assertSent(function ($request) use ($message) {
            if (! str_ends_with($request->url(), '/messages')) {
                return false;
            }
            $this->assertSame('document', $request['type']);
            $this->assertSame('525512345678', $request['to']);
            $this->assertSame(['id' => '98765', 'caption' => self::CAPTION, 'filename' => 'presentacion.pdf'], $request['document']);
            $this->assertSame($message->request_id, $request['biz_opaque_callback_data']);
            $this->assertArrayNotHasKey('text', $request->data());
            $this->assertArrayNotHasKey('link', $request['document']);
            return true;
        });
        Http::assertSentCount(2);
        $this->assertNoOpenAiRequests();
    }

    private function assertNoOpenAiRequests(): void
    {
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.openai.com'));
    }

    private function invalidateResource(CampaignResource $resource, Campaign $campaign, string $change): void
    {
        match ($change) {
            'archived' => $resource->delete(),
            'disabled' => $resource->update(['enabled' => false]),
            'not-approved' => $resource->update(['auto_send' => false]),
            'empty-condition' => $resource->update(['send_condition' => '']),
            'other-campaign' => $resource->update(['campaign_id' => Campaign::create([
                'company_id' => $campaign->company_id, 'name' => 'Otra campaña', 'status' => 'active',
            ])->id]),
            'missing-file' => Storage::disk('local')->delete($resource->path),
            'tampered-file' => Storage::disk('local')->put($resource->path, self::PDF.'modified'),
        };
    }

    private function changeQuestion(Campaign $campaign, string $change): void
    {
        $settings = $campaign->fresh()->ai_settings;
        if ($change === 'disabled') {
            $settings['questions'][0]['enabled'] = false;
        } elseif ($change === 'caption') {
            $settings['questions'][0]['buttons'][0]['caption'] = 'Un texto aprobado posteriormente.';
        } elseif ($change === 'resource') {
            $settings['questions'][0]['buttons'][0]['resource_id'] += 1000;
        } else {
            $settings['questions'][0]['buttons'][0] = ['id' => 'recibir', 'title' => 'Recibir archivo', 'action' => 'continue'];
        }
        $campaign->update(['ai_settings' => $settings]);
    }
}
