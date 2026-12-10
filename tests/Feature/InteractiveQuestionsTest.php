<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InteractiveQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private const OPENAI = 'https://api.openai.com/v1/responses';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(12, 0));
        Http::preventStrayRequests();
        config(['ai.api_key' => 'sk-fake-test', 'ai.model' => 'gpt-5.4-mini',
            'whatsapp.verify_token' => 'test-verify',
            'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'interactive-tests', 'whatsapp.default_campaign_key' => null,
            'whatsapp.access_token' => 'fake-test-token', 'whatsapp.api_version' => 'v26.0']);
    }

    private function fixture(array $questions, bool $automatic = false): array
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::create(['source_key' => 'interactive-tests', 'name' => 'Farmasoma', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Campaña Prueba', 'status' => 'active',
            'ai_settings' => ['enabled' => true, 'name' => 'Agente campaña', 'mode' => 'per_conversation',
                'instructions' => 'Atiende con claridad.', 'knowledge' => 'Atendemos de lunes a viernes.', 'questions' => $questions]]);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id,
            'wa_id' => '5215512345678', 'phone_number_id' => '123456', 'channel' => 'whatsapp',
            'ai_mode' => $automatic ? 'automatic' : 'supervised', 'ai_paused' => false,
            'ai_activated_by' => $user->id, 'ai_revision' => 1, 'ai_after_message_id' => 0,
            'ai_mode_changed_at' => now()->subMinute()]);
        $source = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'provider_id' => 'wamid.source.'.Str::uuid(), 'type' => 'text', 'body' => 'Hola', 'sent_at' => now(), 'received_at' => now()]);
        $this->actingAs($user);
        return [$user, $conversation, $source, $campaign];
    }

    private function question(array $changes = []): array
    {
        return array_replace(ConversationQuestions::defaults()[0], $changes);
    }

    private function completed(string $text): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant',
            'content' => [['type' => 'output_text', 'text' => $text]]]]];
    }

    private function fakeSelection(string $id = 'orientacion', string $body = ''): void
    {
        Http::fake([self::OPENAI => Http::response($this->completed(json_encode(['body' => $body, 'question_id' => $id]))),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.options']]])]);
    }

    private function draft(Conversation $conversation)
    {
        return $this->postJson(route('marketing.conversations.ai-draft', $conversation));
    }

    private function send(Conversation $conversation, array $payload)
    {
        return $this->postJson(route('marketing.conversations.reply', $conversation),
            array_replace(['request_id' => (string) Str::uuid()], $payload));
    }

    public function test_manual_question_sends_actual_buttons_and_keeps_an_immutable_action_snapshot(): void
    {
        $question = $this->question(['trigger' => 'manual']);
        [, $conversation, , $campaign] = $this->fixture([$question]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.manual']]])]);
        $response = $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertOk();
        $message = Message::findOrFail($response->json('message_id'));
        $this->assertSame('interactive', $message->type);
        $this->assertSame('human', $message->author_type);
        $this->assertSame(ConversationQuestions::payload($question), $message->metadata['interactive']);
        Http::assertSent(function ($request) use ($message, $question) {
            $this->assertSame('interactive', $request['type']);
            $this->assertSame('button', $request['interactive']['type']);
            $this->assertSame($question['body'], $request['interactive']['body']['text']);
            $this->assertSame('fmq:'.$message->id.':asesor', $request['interactive']['action']['buttons'][1]['reply']['id']);
            $this->assertSame('Hablar con asesor', $request['interactive']['action']['buttons'][1]['reply']['title']);
            $this->assertCount(3, $request['interactive']['action']['buttons']);
            $this->assertArrayNotHasKey('action', $request['interactive']['action']['buttons'][1]);
            return true;
        });
        $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['questions' => []])]);
        $this->assertSame('handoff', $message->fresh()->metadata['interactive']['buttons'][1]['action']);
        Http::assertSentCount(1);
    }

    public function test_question_keeps_agent_campaign_after_a_different_ad_referral_and_selection_remains_valid(): void
    {
        $question = $this->question(['trigger' => 'manual']);
        [, $conversation, $source, $agentCampaign] = $this->fixture([$question]);
        $referralCampaign = Campaign::create(['company_id' => $conversation->company_id, 'name' => 'Otra campaña', 'status' => 'active']);
        $source->update(['campaign_id' => $referralCampaign->id]);
        config(['whatsapp.app_id' => 'app-test', 'whatsapp.app_secret' => 'test-secret']);
        Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.plain-referral']]])
            ->push(['messages' => [['id' => 'wamid.question-campaign']]])]);
        $plain = $this->send($conversation, ['body' => 'Respuesta de texto'])->assertOk();
        $this->assertSame($referralCampaign->id, Message::findOrFail($plain->json('message_id'))->campaign_id);
        $sent = $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertOk();
        $outgoing = Message::findOrFail($sent->json('message_id'));
        $this->assertSame($agentCampaign->id, $outgoing->campaign_id);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
            'messages' => [['id' => 'wamid.selection', 'from' => $conversation->wa_id, 'timestamp' => (string) now()->timestamp,
                'context' => ['id' => 'wamid.question-campaign'], 'type' => 'interactive', 'interactive' => ['type' => 'button_reply',
                    'button_reply' => ['id' => 'fmq:'.$outgoing->id.':no_interesa', 'title' => 'Título no confiable']]]],
        ]]]]]];
        $json = json_encode($payload);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'test-secret')], $json)->assertOk();
        $selection = Message::where('provider_id', 'wamid.selection')->firstOrFail();
        $this->assertSame('stop', data_get($selection->metadata, 'question_reply.action'));
        $this->assertSame($agentCampaign->id, $selection->campaign_id);
        $this->assertSame('No me interesa', $selection->body);
        $this->assertNotNull($conversation->fresh()->marketing_opted_out_at);
        Http::assertSentCount(2);
        Queue::assertNothingPushed();
    }

    public function test_manual_question_requires_current_campaign_and_exact_approved_body(): void
    {
        $question = $this->question();
        [, $conversation, , $campaign] = $this->fixture([$question]);
        Http::fake();
        $this->send($conversation, ['body' => 'Texto cambiado', 'question_id' => $question['id']])->assertUnprocessable();
        $this->send($conversation, ['body' => $question['body'], 'question_id' => 'unknown'])->assertUnprocessable();
        $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['questions' => [$this->question(['enabled' => false])]])]);
        $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertUnprocessable();
        $conversation->update(['campaign_id' => null]);
        $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertUnprocessable();
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertNothingSent();
    }

    public function test_manual_options_are_idempotent_and_cannot_be_replaced_by_other_options(): void
    {
        $first = $this->question();
        $second = $this->question(['id' => 'other']);
        [, $conversation] = $this->fixture([$first, $second]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.once']]])]);
        $payload = ['request_id' => (string) Str::uuid(), 'body' => $first['body'], 'question_id' => $first['id']];
        $initial = $this->send($conversation, $payload)->assertOk();
        $this->send($conversation, $payload)->assertOk()->assertJsonPath('message_id', $initial->json('message_id'));
        $this->send($conversation, array_replace($payload, ['question_id' => 'other']))->assertConflict();
        $this->assertSame(1, Message::where('direction', 'out')->count());
        Http::assertSentCount(1);
    }

    public function test_ambiguous_button_send_is_not_replayed(): void
    {
        $question = $this->question();
        [, $conversation] = $this->fixture([$question]);
        $attempts = 0;
        Http::fake(['graph.facebook.com/*' => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('Simulated uncertain transport');
        }]);
        $payload = ['request_id' => (string) Str::uuid(), 'body' => $question['body'], 'question_id' => $question['id']];
        $this->send($conversation, $payload)->assertStatus(503);
        $this->send($conversation, $payload)->assertStatus(503);
        $this->assertSame(1, $attempts);
        $this->assertDatabaseHas('messages', ['type' => 'interactive', 'delivery_status' => 'unknown']);
        $this->assertSame([], ConversationQuestions::eligible($conversation->fresh()));
    }

    public function test_options_preserve_the_service_window_and_access_checks(): void
    {
        $question = $this->question();
        [, $conversation, $source] = $this->fixture([$question]);
        Http::fake();
        $source->update(['sent_at' => now()->subHours(25)]);
        $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertUnprocessable();
        $source->update(['sent_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'viewer', 'active' => true]));
        $this->send($conversation, ['body' => $question['body'], 'question_id' => $question['id']])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_model_can_select_only_saved_enabled_ai_questions_and_body_is_server_owned(): void
    {
        $questions = [$this->question(), $this->question(['id' => 'manual', 'trigger' => 'manual']), $this->question(['id' => 'disabled', 'enabled' => false])];
        [, $conversation] = $this->fixture($questions);
        $this->fakeSelection('orientacion', 'Unapproved body that must be ignored');
        $response = $this->draft($conversation)->assertCreated()->assertJsonPath('body', $questions[0]['body']);
        $draft = AiReplyDraft::findOrFail($response->json('draft_id'));
        $this->assertSame(ConversationQuestions::payload($questions[0]), $draft->interactive);
        $this->assertSame($conversation->campaign_id, $draft->agent_snapshot['campaign_id']);
        Http::assertSent(function ($request) {
            $format = $request['text']['format'];
            $this->assertSame('json_schema', $format['type']);
            $this->assertTrue($format['strict']);
            $this->assertFalse($format['schema']['additionalProperties']);
            $this->assertSame(['', 'orientacion'], $format['schema']['properties']['question_id']['enum']);
            $this->assertSame(['body', 'question_id'], $format['schema']['required']);
            $context = json_decode($request['input'][0]['content'], true);
            $this->assertCount(1, $context['preguntas_disponibles']);
            return true;
        });
        $this->send($conversation, ['body' => $draft->body, 'draft_id' => $draft->id, 'question_id' => 'orientacion'])->assertOk();
        $this->assertDatabaseHas('messages', ['type' => 'interactive', 'author_type' => 'ai_assisted']);
        Http::assertSentCount(2);
    }

    public function test_numeric_question_identifiers_remain_strings_in_the_model_schema(): void
    {
        [, $conversation] = $this->fixture([$this->question(['id' => '123'])]);
        $this->fakeSelection('123');
        $this->draft($conversation)->assertCreated()->assertJsonPath('interactive.question_id', '123');
        Http::assertSent(fn ($request) => $request['text']['format']['schema']['properties']['question_id']['enum'] === ['', '123']);
    }

    public function test_unknown_model_question_or_refusal_cannot_create_a_draft(): void
    {
        [, $conversation] = $this->fixture([$this->question()]);
        Http::fake([self::OPENAI => Http::sequence()
            ->push($this->completed('{"body":"","question_id":"forged"}'))
            ->push(['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [
                ['type' => 'refusal', 'refusal' => 'Unable'], ['type' => 'output_text', 'text' => '{"body":"","question_id":"orientacion"}'],
            ]]]])]);
        $this->draft($conversation)->assertStatus(502);
        $this->draft($conversation)->assertStatus(502)->assertJsonPath('message', 'La IA no pudo preparar una respuesta para esta consulta. Solicita la revisión de un asesor.');
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
    }

    public function test_plain_reply_remains_available_with_questions_and_legacy_plain_mode_without_them(): void
    {
        [, $conversation, , $campaign] = $this->fixture([$this->question()]);
        $calls = 0;
        Http::fake([self::OPENAI => function ($request) use (&$calls) {
            if ($calls++ === 0) {
                return Http::response($this->completed('{"body":"Atendemos de lunes a viernes.","question_id":""}'));
            }
            $this->assertArrayNotHasKey('text', $request->data());
            return Http::response($this->completed('Respuesta normal sin JSON.'));
        }]);
        $response = $this->draft($conversation)->assertCreated()->assertJsonPath('body', 'Atendemos de lunes a viernes.');
        $this->assertNull(AiReplyDraft::findOrFail($response->json('draft_id'))->interactive);
        $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['questions' => [$this->question(['trigger' => 'manual'])]])]);
        $this->draft($conversation)->assertCreated()->assertJsonPath('body', 'Respuesta normal sin JSON.');
    }

    public function test_first_message_question_is_deterministic_and_never_repeats_after_a_response(): void
    {
        $question = $this->question(['trigger' => 'first_message']);
        [, $conversation] = $this->fixture([$question]);
        Http::fake();
        config(['ai.api_key' => null]);
        $this->draft($conversation)->assertCreated()->assertJsonPath('body', $question['body']);
        $this->assertSame('configured-question', AiReplyDraft::sole()->model);
        Http::assertNothingSent();
        $conversation->messages()->create(['direction' => 'out', 'type' => 'text', 'body' => 'Un humano ya respondió', 'delivery_status' => 'delivered', 'sent_at' => now()]);
        $this->assertSame([], ConversationQuestions::eligible($conversation->fresh()));
        $this->draft($conversation)->assertStatus(503);
    }

    public function test_first_message_question_does_not_apply_to_an_existing_conversation(): void
    {
        [, $conversation] = $this->fixture([$this->question(['trigger' => 'first_message'])]);
        $conversation->messages()->create(['direction' => 'in', 'body' => 'Otra pregunta', 'sent_at' => now()]);
        $this->assertSame([], ConversationQuestions::eligible($conversation));
    }

    public static function staleChanges(): array
    {
        return [['settings'], ['campaign'], ['new_incoming'], ['revision']];
    }

    #[DataProvider('staleChanges')]
    public function test_stale_interactive_draft_is_rejected_before_sending(string $change): void
    {
        [, $conversation, , $campaign] = $this->fixture([$this->question()]);
        $this->fakeSelection();
        $draft = $this->draft($conversation)->assertCreated()->json();
        if ($change === 'settings') {
            $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['questions' => [$this->question(['body' => 'Otra pregunta'])]])]);
        } elseif ($change === 'campaign') {
            $conversation->update(['campaign_id' => null]);
        } elseif ($change === 'revision') {
            $conversation->increment('ai_revision');
        } else {
            $conversation->messages()->create(['direction' => 'in', 'body' => 'Otra consulta', 'sent_at' => now()]);
        }
        $this->send($conversation, ['body' => $draft['body'], 'draft_id' => $draft['draft_id']])->assertConflict();
        $this->assertNull(AiReplyDraft::findOrFail($draft['draft_id'])->used_at);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertSentCount(1);
    }

    public function test_automatic_worker_delivers_buttons_once_using_the_saved_question(): void
    {
        [$user, $conversation, $source, $campaign] = $this->fixture([$this->question()], true);
        Queue::fake();
        $this->fakeSelection();
        app(AutomaticConversationReply::class)->enqueue($source, $conversation, $conversation->company);
        $run = AutomaticReplyRun::sole();
        app(AutomaticConversationReply::class)->process($run->id);
        $this->assertSame('sent', $run->fresh()->status);
        $outgoing = Message::where('direction', 'out')->sole();
        $this->assertSame('interactive', $outgoing->type);
        $this->assertSame('ai_automatic', $outgoing->author_type);
        $this->assertSame('orientacion', $outgoing->metadata['interactive']['question_id']);
        $this->assertSame([], ConversationQuestions::eligible($conversation->fresh()));
        app(AutomaticConversationReply::class)->process($run->id);
        Http::assertSentCount(2);
    }

    public static function invalidQuestions(): array
    {
        $base = ConversationQuestions::defaults()[0];
        return [
            'too long title' => [[array_replace($base, ['buttons' => [['id' => 'one', 'title' => str_repeat('é', 21), 'action' => 'continue']]])]],
            'too many buttons' => [[array_replace($base, ['buttons' => array_merge($base['buttons'], [['id' => 'four', 'title' => 'Cuarto', 'action' => 'continue']])])]],
            'unknown action' => [[array_replace($base, ['buttons' => [['id' => 'one', 'title' => 'Uno', 'action' => 'external_url']]])]],
            'duplicate button id' => [[array_replace($base, ['buttons' => [$base['buttons'][0], array_replace($base['buttons'][1], ['id' => 'informacion'])]])]],
            'duplicate question id' => [[$base, $base]],
            'missing ai condition' => [[array_replace($base, ['condition' => ''])]],
            'too long body' => [[array_replace($base, ['body' => str_repeat('a', 1025)])]],
            'too many questions' => [array_fill(0, 11, $base)],
            'resource missing id' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'caption' => 'Aquí está.']]])]],
            'resource missing caption' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'resource_id' => 1]]])]],
            'resource nonpositive id' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'resource_id' => 0, 'caption' => 'Aquí está.']]])]],
            'resource blank caption' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'resource_id' => 1, 'caption' => '   ']]])]],
            'resource caption too long' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'resource_id' => 1, 'caption' => str_repeat('á', 1025)]]])]],
            'legacy action with resource fields' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Seguir', 'action' => 'continue', 'resource_id' => 1, 'caption' => 'Aquí está.']]])]],
            'resource with unknown field' => [[array_replace($base, ['buttons' => [['id' => 'file', 'title' => 'Flyer', 'action' => 'send_resource', 'resource_id' => 1, 'caption' => 'Aquí está.', 'path' => 'private.txt']]])]],
        ];
    }

    #[DataProvider('invalidQuestions')]
    public function test_question_schema_rejects_invalid_or_ambiguous_options(array $questions): void
    {
        $this->expectException(ValidationException::class);
        ConversationQuestions::normalize($questions);
    }

    public function test_question_schema_accepts_unicode_limits_and_line_endings(): void
    {
        $question = $this->question(['body' => "Hola\r\n¿Qué necesitas?", 'buttons' => [['id' => 'yes', 'title' => str_repeat('é', 20), 'action' => 'continue']]]);
        $decoded = ConversationQuestions::decode(json_encode([$question]));
        $this->assertSame("Hola\n¿Qué necesitas?", $decoded[0]['body']);
        $this->assertSame(20, mb_strlen($decoded[0]['buttons'][0]['title']));
    }

    public function test_resource_button_normalizes_caption_without_adding_fields_to_legacy_buttons(): void
    {
        $question = $this->question(['buttons' => [
            ['id' => 'flyer', 'title' => 'Enviar flyer', 'action' => 'send_resource', 'resource_id' => 12, 'caption' => "  Aquí está.\r\nGracias.  "],
            ['id' => 'seguir', 'title' => 'Seguir', 'action' => 'continue'],
        ]]);
        $result = ConversationQuestions::normalize([$question])[0];
        $this->assertSame("Aquí está.\nGracias.", $result['buttons'][0]['caption']);
        $this->assertSame(12, $result['buttons'][0]['resource_id']);
        $this->assertSame($question['buttons'][1], $result['buttons'][1]);
    }

    private function buttonResource(Campaign $campaign): CampaignResource
    {
        Storage::fake('local');
        $contents = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $contents);
        return CampaignResource::create([
            'campaign_id' => $campaign->id, 'request_id' => (string) Str::uuid(), 'name' => 'Flyer',
            'enabled' => true, 'auto_send' => true, 'send_condition' => 'Cuando pidan el flyer.',
            'original_name' => 'flyer.pdf', 'mime_type' => 'application/pdf', 'size' => strlen($contents),
            'path' => $path, 'checksum' => hash('sha256', $contents),
        ]);
    }

    private function saveResourceQuestion(Campaign $campaign, CampaignResource $resource, bool $enabled = true)
    {
        $question = $this->question(['enabled' => $enabled, 'buttons' => [
            ['id' => 'flyer', 'title' => 'Enviar flyer', 'action' => 'send_resource', 'resource_id' => $resource->id, 'caption' => 'Te comparto el flyer.'],
        ]]);
        return $this->patchJson(route('marketing.campaigns.agent.update', $campaign), [
            'enabled' => true, 'name' => 'Asistente', 'attention_mode' => 'supervised', 'questions_json' => json_encode([$question]),
        ]);
    }

    public function test_campaign_settings_accept_an_approved_resource_and_preserve_archived_references_only_when_disabled(): void
    {
        [, , , $campaign] = $this->fixture([]);
        $resource = $this->buttonResource($campaign);
        $this->saveResourceQuestion($campaign, $resource)->assertOk()->assertJsonPath('questions.0.buttons.0.resource_id', $resource->id);
        $resource->delete();
        $this->saveResourceQuestion($campaign, $resource)->assertUnprocessable()->assertJsonValidationErrors('questions.0.buttons.0.resource_id');
        $this->saveResourceQuestion($campaign, $resource, false)->assertOk()->assertJsonPath('questions.0.enabled', false);
        $this->assertSame($resource->id, $campaign->fresh()->ai_settings['questions'][0]['buttons'][0]['resource_id']);
        Http::assertNothingSent();
    }

    public static function unavailableButtonResources(): array
    {
        return array_map(fn ($state) => [$state], ['foreign', 'missing', 'disabled', 'unapproved', 'condition', 'file', 'corrupt']);
    }

    #[DataProvider('unavailableButtonResources')]
    public function test_campaign_settings_reject_unavailable_resources_without_changing_questions(string $state): void
    {
        [, , , $campaign] = $this->fixture([]);
        $resource = $this->buttonResource($campaign);
        if ($state === 'foreign') {
            $other = Campaign::create(['company_id' => $campaign->company_id, 'name' => 'Otra', 'status' => 'active']);
            $resource->update(['campaign_id' => $other->id]);
        } elseif ($state === 'missing') { $resource->forceDelete(); }
        elseif ($state === 'disabled') { $resource->update(['enabled' => false]); }
        elseif ($state === 'unapproved') { $resource->update(['auto_send' => false]); }
        elseif ($state === 'condition') { $resource->update(['send_condition' => '']); }
        elseif ($state === 'file') { Storage::disk('local')->delete($resource->path); }
        elseif ($state === 'corrupt') { Storage::disk('local')->put($resource->path, 'Changed'); }
        $this->saveResourceQuestion($campaign, $resource)->assertUnprocessable()->assertJsonValidationErrors('questions.0.buttons.0.resource_id');
        $this->assertSame([], $campaign->fresh()->ai_settings['questions']);
        if (in_array($state, ['foreign', 'missing'], true)) {
            $this->saveResourceQuestion($campaign, $resource, false)->assertUnprocessable();
        }
        Http::assertNothingSent();
    }
}
