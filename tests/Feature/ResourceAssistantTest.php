<?php

namespace Tests\Feature;

use App\Models\AiReplyDraft;
use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ConversationAssistant;
use App\Support\ConversationQuestions;
use App\Support\ConversationResources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResourceAssistantTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.openai.com/v1/responses';
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(12, 0));
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['ai.api_key' => 'fake-test-key', 'ai.model' => 'gpt-5.4-mini']);
    }

    private function fixture(bool $automatic = false, array $questions = []): array
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::create(['name' => 'Farmasoma', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Prueba', 'status' => 'active',
            'ai_settings' => ['enabled' => true, 'name' => 'Asistente', 'attention_mode' => 'per_conversation',
                'instructions' => 'Atiende con claridad.', 'knowledge' => 'Klini es una plataforma.', 'questions' => $questions]]);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id,
            'channel' => 'whatsapp', 'ai_mode' => $automatic ? 'automatic' : 'supervised', 'ai_paused' => false,
            'ai_activated_by' => $user->id, 'ai_revision' => 1, 'ai_after_message_id' => 0,
            'ai_mode_changed_at' => now()->subMinute()]);
        $source = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'type' => 'text', 'body' => 'Tienes alguna presentación que me puedas enviar?', 'sent_at' => now(), 'received_at' => now()]);
        $resource = $this->resource($campaign);
        $this->actingAs($user);
        return [$user, $conversation, $source, $campaign, $resource];
    }

    private function resource(Campaign $campaign, array $changes = []): CampaignResource
    {
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, self::PDF);
        return CampaignResource::create(array_replace([
            'campaign_id' => $campaign->id, 'request_id' => (string) Str::uuid(), 'name' => 'Flyer Klini',
            'description' => 'Presentación de la plataforma.', 'enabled' => true, 'auto_send' => true,
            'send_condition' => 'Cuando pidan más información, presentación, folleto o flyer.',
            'original_name' => 'flyer.pdf', 'mime_type' => 'application/pdf', 'size' => strlen(self::PDF),
            'path' => $path, 'checksum' => hash('sha256', self::PDF),
        ], $changes));
    }

    private function completed(array|string $selection): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant',
            'content' => [['type' => 'output_text', 'text' => is_string($selection) ? $selection : json_encode($selection)]]]]];
    }

    private function draft(Conversation $conversation)
    {
        return $this->postJson(route('marketing.conversations.ai-draft', $conversation));
    }

    public function test_flyer_is_selected_as_real_attachment_before_a_generic_first_question(): void
    {
        $question = array_replace(ConversationQuestions::defaults()[0], ['trigger' => 'first_message']);
        [, $conversation, , , $resource] = $this->fixture(false, [$question]);
        Http::fake([self::ENDPOINT => Http::response($this->completed([
            'body' => 'Te comparto el flyer.', 'question_id' => '', 'resource_id' => (string) $resource->id,
        ]))]);
        $response = $this->draft($conversation)->assertCreated();
        $this->assertSame(['resource_id', 'name', 'original_name', 'mime_type', 'size'], array_keys($response->json('attachment')));
        $draft = AiReplyDraft::findOrFail($response->json('draft_id'));
        $this->assertNull($draft->interactive);
        $this->assertSame(ConversationResources::payload($resource), $draft->attachment);
        $this->assertSame('Te comparto el flyer.', $draft->body);
        Http::assertSent(function ($request) use ($resource) {
            $input = json_decode($request['input'][0]['content'], true);
            $this->assertSame((string) $resource->id, $input['recursos_disponibles'][0]['id']);
            $this->assertSame(['', (string) $resource->id], $request['text']['format']['schema']['properties']['resource_id']['enum']);
            $this->assertStringNotContainsString($resource->path, $request['input'][0]['content']);
            $this->assertStringNotContainsString($resource->checksum, $request['input'][0]['content']);
            $this->assertStringContainsString('Da prioridad al archivo', $request['instructions']);
            $this->assertSame(['resource_id', 'question_id', 'body'], array_keys($request['text']['format']['schema']['properties']));
            return true;
        });
        Http::assertSentCount(1);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
    }

    public function test_automatic_draft_uses_same_attachment_contract_without_sending_from_generator(): void
    {
        [$user, $conversation, $source, , $resource] = $this->fixture(true);
        Http::fake([self::ENDPOINT => Http::response($this->completed([
            'body' => '', 'question_id' => '', 'resource_id' => (string) $resource->id,
        ]))]);
        $draft = app(ConversationAssistant::class)->generateAutomatic($conversation, $user, $source, 1);
        $this->assertSame(ConversationResources::payload($resource), $draft->attachment);
        $this->assertSame('Te comparto el archivo con más información.', $draft->body);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertSentCount(1);
    }

    public function test_catalog_excludes_other_campaign_disabled_unapproved_missing_corrupt_and_oversize_resources(): void
    {
        [, $conversation, , $campaign, $resource] = $this->fixture();
        $this->resource($campaign, ['enabled' => false]);
        $this->resource($campaign, ['auto_send' => false]);
        $this->resource($campaign, ['send_condition' => ' ']);
        $missing = $this->resource($campaign);
        Storage::disk('local')->delete($missing->path);
        $corrupt = $this->resource($campaign);
        Storage::disk('local')->put($corrupt->path, '<?php echo "not pdf";');
        $this->resource($campaign, ['size' => 11 * 1024 * 1024]);
        $this->resource($campaign, ['path' => '../meta-access-token.txt']);
        $other = Campaign::create(['company_id' => $campaign->company_id, 'name' => 'Other', 'status' => 'active']);
        $this->resource($other);
        $this->assertSame([$resource->id], array_keys(ConversationResources::eligible($conversation)));
    }

    public static function invalidSelections(): array
    {
        return [
            'foreign-id' => [['body' => 'Te comparto.', 'question_id' => '', 'resource_id' => '999999']],
            'both' => [['body' => 'Te comparto.', 'question_id' => 'orientacion', 'resource_id' => 'RESOURCE']],
            'integer-id' => [['body' => 'Te comparto.', 'question_id' => '', 'resource_id' => 1]],
            'long-caption' => [['body' => str_repeat('á', 1025), 'question_id' => '', 'resource_id' => 'RESOURCE']],
            'extra-field' => [['body' => 'Te comparto.', 'question_id' => '', 'resource_id' => 'RESOURCE', 'path' => 'secret']],
        ];
    }

    #[DataProvider('invalidSelections')]
    public function test_unapproved_model_selections_never_create_drafts(array $selection): void
    {
        [, $conversation, , , $resource] = $this->fixture();
        if (($selection['resource_id'] ?? null) === 'RESOURCE') {
            $selection['resource_id'] = (string) $resource->id;
        }
        Http::fake([self::ENDPOINT => Http::response($this->completed($selection))]);
        $this->draft($conversation)->assertStatus(502);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
    }

    public function test_disabled_resource_during_generation_cancels_draft(): void
    {
        [, $conversation, , , $resource] = $this->fixture();
        Http::fake([self::ENDPOINT => function () use ($resource) {
            $resource->update(['enabled' => false]);
            return Http::response($this->completed(['body' => 'Te comparto el flyer.', 'question_id' => '', 'resource_id' => (string) $resource->id]));
        }]);
        $this->draft($conversation)->assertConflict();
        $this->assertDatabaseCount('ai_reply_drafts', 0);
    }

    public function test_changed_condition_during_generation_cancels_draft(): void
    {
        [, $conversation, , , $resource] = $this->fixture();
        Http::fake([self::ENDPOINT => function () use ($resource) {
            $resource->update(['send_condition' => 'Sólo después de registrarse.']);
            return Http::response($this->completed(['body' => 'Te comparto el flyer.', 'question_id' => '', 'resource_id' => (string) $resource->id]));
        }]);
        $this->draft($conversation)->assertConflict();
        $this->assertDatabaseCount('ai_reply_drafts', 0);
    }

    public function test_text_reply_remains_possible_and_history_identifies_delivered_resource(): void
    {
        [, $conversation, $source, , $resource] = $this->fixture();
        $conversation->messages()->create(['campaign_id' => $resource->campaign_id, 'direction' => 'out',
            'type' => 'document', 'body' => 'Te comparto el flyer.', 'delivery_status' => 'delivered', 'sent_at' => now()->subMinute(),
            'metadata' => ['attachment' => ConversationResources::presentation(ConversationResources::payload($resource))]]);
        $source->update(['body' => 'Gracias, ya lo recibí.']);
        Http::fake([self::ENDPOINT => Http::response($this->completed(['body' => 'Con gusto.', 'question_id' => '', 'resource_id' => '']))]);
        $this->draft($conversation)->assertCreated();
        $this->assertNull(AiReplyDraft::sole()->attachment);
        Http::assertSent(function ($request) {
            $input = json_decode($request['input'][0]['content'], true);
            $this->assertTrue(collect($input['historial_de_conversacion'])->contains(fn ($entry) => ($entry['archivo_enviado'] ?? '') === 'Flyer Klini'));
            $this->assertStringContainsString('No repitas un recurso', $request['instructions']);
            return true;
        });
    }
}