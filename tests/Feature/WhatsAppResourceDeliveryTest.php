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
use App\Services\WhatsAppSender;
use App\Support\ConversationResources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WhatsAppResourceDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(12, 0));
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'resource-delivery-tests', 'whatsapp.default_campaign_key' => null,
            'whatsapp.access_token' => 'fake-test-token', 'whatsapp.api_version' => 'v26.0']);
    }

    private function fixture(bool $automatic = false, bool $image = false): array
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $company = Company::create(['source_key' => 'resource-delivery-tests', 'name' => 'Farmasoma', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Campaña Prueba', 'status' => 'active',
            'ai_settings' => ['enabled' => true, 'name' => 'Agente campaña', 'mode' => 'per_conversation',
                'instructions' => 'Comparte el flyer cuando lo soliciten.', 'knowledge' => 'Plataforma Klini.', 'questions' => []]]);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id,
            'wa_id' => '5215512345678', 'phone_number_id' => '123456', 'channel' => 'whatsapp',
            'ai_mode' => $automatic ? 'automatic' : 'supervised', 'ai_paused' => false,
            'ai_activated_by' => $user->id, 'ai_revision' => 1, 'ai_after_message_id' => 0,
            'ai_mode_changed_at' => now()->subMinute()]);
        $source = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'provider_id' => 'wamid.source.'.Str::uuid(), 'type' => 'text', 'body' => 'Sí, quiero el flyer', 'sent_at' => now(), 'received_at' => now()]);
        $contents = $image ? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9ZlGAAAAAASUVORK5CYII=') : "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().($image ? '.png' : '.pdf');
        Storage::disk('local')->put($path, $contents);
        $resource = CampaignResource::create(['campaign_id' => $campaign->id, 'created_by' => $user->id,
            'request_id' => (string) Str::uuid(), 'name' => 'Flyer Klini', 'description' => 'Resumen de beneficios',
            'enabled' => true, 'auto_send' => true, 'send_condition' => 'Cuando el cliente solicite el flyer.',
            'original_name' => $image ? 'Flyer.png' : 'Flyer.pdf', 'mime_type' => $image ? 'image/png' : 'application/pdf',
            'size' => strlen($contents), 'path' => $path, 'checksum' => hash('sha256', $contents)]);
        $draft = AiReplyDraft::create(['conversation_id' => $conversation->id, 'user_id' => $user->id,
            'source_message_id' => $source->id, 'body' => 'Te comparto el flyer de Klini.', 'model' => 'test-model',
            'attachment' => ConversationResources::payload($resource),
            'agent_snapshot' => ['campaign_id' => $campaign->id, 'settings' => $conversation->agentSettings(), 'revision' => $conversation->ai_revision]]);
        $this->actingAs($user);
        return [$user, $conversation, $source, $campaign, $resource, $draft];
    }

    private function fakeDelivery(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => '98765']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.resource']]]),
        ]);
    }

    private function send(User $user, Conversation $conversation, AiReplyDraft $draft, ?string $requestId = null, ?AutomaticReplyRun $run = null): Message
    {
        return app(WhatsAppSender::class)->send($user, $conversation, $draft->body, $requestId ?? (string) Str::uuid(), $draft->id, $run);
    }

    public static function types(): array
    {
        return ['PDF' => [false, 'document'], 'PNG' => [true, 'image']];
    }

    #[DataProvider('types')]
    public function test_approved_private_file_is_uploaded_and_delivered_as_one_message(bool $image, string $type): void
    {
        [$user, $conversation, , , $resource, $draft] = $this->fixture(image: $image);
        $this->fakeDelivery();
        $message = $this->send($user, $conversation, $draft);
        $this->assertSame('sent', $message->delivery_status);
        $this->assertSame($type, $message->type);
        $this->assertSame('ai_assisted', $message->author_type);
        $this->assertSame(ConversationResources::payload($resource), $message->metadata['attachment']);
        $this->assertArrayNotHasKey('path', $message->metadata['attachment']);
        Http::assertSent(function ($request) use ($resource) {
            if (! str_ends_with($request->url(), '/media')) { return false; }
            $this->assertTrue($request->hasFile('file', Storage::disk('local')->get($resource->path), $resource->original_name));
            $parts = collect($request->data())->keyBy('name');
            $this->assertSame('whatsapp', $parts['messaging_product']['contents']);
            $this->assertSame($resource->mime_type, $parts['type']['contents']);
            $this->assertSame($resource->mime_type, $parts['file']['headers']['Content-Type']);
            return true;
        });
        Http::assertSent(function ($request) use ($message, $type, $resource) {
            if (! str_ends_with($request->url(), '/messages')) { return false; }
            $this->assertSame($type, $request['type']);
            $this->assertSame(['id' => '98765', 'caption' => $message->body] + ($type === 'document' ? ['filename' => $resource->original_name] : []), $request[$type]);
            $this->assertSame($message->request_id, $request['biz_opaque_callback_data']);
            $this->assertArrayNotHasKey('text', $request->data());
            $this->assertArrayNotHasKey('link', $request[$type]);
            return true;
        });
        Http::assertSentCount(2);
    }

    public function test_automatic_attachment_is_sent_once_and_reservation_does_not_invalidate_itself(): void
    {
        [$user, $conversation, $source, , , $draft] = $this->fixture(automatic: true);
        $this->fakeDelivery();
        $run = AutomaticReplyRun::create(['conversation_id' => $conversation->id, 'source_message_id' => $source->id,
            'user_id' => $user->id, 'revision' => $conversation->ai_revision, 'assigned_to' => null,
            'settings_hash' => AutomaticConversationReply::settingsHash($conversation->company, $conversation),
            'request_id' => (string) Str::uuid(), 'status' => 'processing', 'draft_id' => $draft->id]);
        $message = $this->send($user, $conversation, $draft, $run->request_id, $run);
        $this->assertSame('sent', $message->delivery_status);
        $this->assertSame('ai_automatic', $message->author_type);
        $this->assertSame($message->id, $this->send($user, $conversation, $draft, $run->request_id, $run)->id);
        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(2);
    }

    public static function automaticUploadChanges(): array
    {
        return [['run-cancelled'], ['run-revision'], ['mode'], ['new-incoming']];
    }

    #[DataProvider('automaticUploadChanges')]
    public function test_automatic_run_is_revalidated_after_upload(string $change): void
    {
        [$user, $conversation, $source, , , $draft] = $this->fixture(automatic: true);
        $run = AutomaticReplyRun::create(['conversation_id' => $conversation->id, 'source_message_id' => $source->id,
            'user_id' => $user->id, 'revision' => $conversation->ai_revision, 'assigned_to' => null,
            'settings_hash' => AutomaticConversationReply::settingsHash($conversation->company, $conversation),
            'request_id' => (string) Str::uuid(), 'status' => 'processing', 'draft_id' => $draft->id]);
        Http::fake(['graph.facebook.com/*/media' => function () use ($change, $conversation, $run) {
            if ($change === 'run-cancelled') { $run->update(['status' => 'cancelled']); }
            elseif ($change === 'run-revision') { $run->increment('revision'); }
            elseif ($change === 'mode') { $conversation->update(['ai_mode' => 'supervised']); }
            else { $conversation->messages()->create(['direction' => 'in', 'body' => 'Otra consulta', 'sent_at' => now()]); }
            return Http::response(['id' => '98765']);
        }]);
        $message = $this->send($user, $conversation, $draft, $run->request_id, $run);
        $this->assertSame('failed', $message->delivery_status);
        $this->assertSame('attachment_context_changed', $message->failure_code);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
    }

    public function test_unapproved_user_cannot_send_a_resource_draft(): void
    {
        [, $conversation, , , , $draft] = $this->fixture();
        Http::fake();
        $viewer = User::factory()->create(['role' => 'viewer', 'active' => true]);
        try {
            $this->send($viewer, $conversation, $draft);
            $this->fail('A viewer cannot deliver campaign resources.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        Http::assertNothingSent();
        $this->assertNull($draft->fresh()->used_at);
    }

    public static function invalidResourceChanges(): array
    {
        return array_map(fn ($value) => [$value], ['disabled', 'not-approved', 'archived', 'cross-campaign', 'changed-caption', 'tampered-file', 'missing-file', 'oversized-image', 'oversized-pdf', 'stale-source', 'ai-off', 'handoff']);
    }

    #[DataProvider('invalidResourceChanges')]
    public function test_invalid_or_stale_resources_never_reach_meta(string $change): void
    {
        [$user, $conversation, $source, , $resource, $draft] = $this->fixture(image: $change === 'oversized-image');
        Http::fake();
        if ($change === 'disabled') { $resource->update(['enabled' => false]); }
        elseif ($change === 'not-approved') { $resource->update(['auto_send' => false]); }
        elseif ($change === 'archived') { $resource->delete(); }
        elseif ($change === 'cross-campaign') {
            $other = Campaign::create(['company_id' => $conversation->company_id, 'name' => 'Otra', 'status' => 'active']);
            $resource->update(['campaign_id' => $other->id]);
        } elseif ($change === 'changed-caption') { $resource->update(['send_condition' => 'Otra condición aprobada']); }
        elseif ($change === 'tampered-file') { Storage::disk('local')->put($resource->path, 'Unexpected replacement'); }
        elseif ($change === 'missing-file') { Storage::disk('local')->delete($resource->path); }
        elseif (str_starts_with($change, 'oversized')) {
            $resource->update(['size' => ($change === 'oversized-image' ? 5 : 10) * 1024 * 1024 + 1]);
            $draft->update(['attachment' => ConversationResources::payload($resource)]);
        } elseif ($change === 'stale-source') { $conversation->messages()->create(['direction' => 'in', 'body' => 'Ahora no', 'sent_at' => now()]); }
        elseif ($change === 'ai-off') { $conversation->update(['ai_mode' => 'off']); }
        elseif ($change === 'handoff') { $source->update(['metadata' => ['handoff' => ['status' => 'pending']]]); }
        try {
            $this->send($user, $conversation, $draft);
            $this->fail('The stale resource should be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertNull($draft->fresh()->used_at);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertNothingSent();
    }

    public static function uploadRaceChanges(): array
    {
        return array_map(fn ($value) => [$value], ['disabled', 'archived', 'condition', 'campaign', 'file', 'ai-off', 'paused', 'handoff', 'new-incoming', 'human-reply', 'user-disabled', 'assignment', 'settings', 'window-expired']);
    }

    #[DataProvider('uploadRaceChanges')]
    public function test_changes_during_upload_cancel_delivery_without_a_text_fallback(string $change): void
    {
        [$user, $conversation, $source, $campaign, $resource, $draft] = $this->fixture();
        Http::fake(['graph.facebook.com/*/media' => function () use ($change, $user, $conversation, $source, $campaign, $resource) {
            if ($change === 'disabled') { $resource->update(['enabled' => false]); }
            elseif ($change === 'archived') { $resource->delete(); }
            elseif ($change === 'condition') { $resource->update(['send_condition' => 'Otra condición']); }
            elseif ($change === 'campaign') { $conversation->update(['campaign_id' => null]); }
            elseif ($change === 'file') { Storage::disk('local')->put($resource->path, 'Changed content'); }
            elseif ($change === 'ai-off') { $conversation->update(['ai_mode' => 'off']); }
            elseif ($change === 'paused') { $conversation->update(['ai_paused' => true]); }
            elseif ($change === 'handoff') { $source->update(['metadata' => ['handoff' => ['status' => 'pending']]]); }
            elseif ($change === 'new-incoming') { $conversation->messages()->create(['direction' => 'in', 'body' => 'Ya no', 'sent_at' => now()]); }
            elseif ($change === 'human-reply') { $conversation->messages()->create(['direction' => 'out', 'body' => 'Ya te atiendo', 'sent_at' => now(), 'delivery_status' => 'sent']); }
            elseif ($change === 'user-disabled') { $user->update(['active' => false]); }
            elseif ($change === 'assignment') { $conversation->update(['assigned_to' => User::factory()->create(['role' => 'admin', 'active' => true])->id]); }
            elseif ($change === 'settings') { $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, ['instructions' => 'Nueva instrucción'])]); }
            elseif ($change === 'window-expired') { $this->travel(25)->hours(); }
            return Http::response(['id' => '98765']);
        }]);
        $message = $this->send($user, $conversation, $draft);
        $this->assertSame('failed', $message->delivery_status);
        $this->assertSame('attachment_context_changed', $message->failure_code);
        $this->assertNull($message->provider_id);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
    }

    public function test_failed_upload_does_not_send_caption_or_retry_the_same_reservation(): void
    {
        [$user, $conversation, , , , $draft] = $this->fixture();
        Http::fake(['graph.facebook.com/*/media' => Http::response(['error' => ['code' => 190, 'message' => 'DO NOT STORE PROVIDER ERROR']], 401)]);
        $requestId = (string) Str::uuid();
        $message = $this->send($user, $conversation, $draft, $requestId);
        $this->assertSame('failed', $message->delivery_status);
        $this->assertSame('media_upload_meta_190', $message->failure_code);
        $this->assertSame($message->id, $this->send($user, $conversation, $draft, $requestId)->id);
        $this->assertStringNotContainsString('DO NOT STORE', $message->toJson());
        Http::assertSentCount(1);
    }

    public function test_upload_timeout_is_known_not_sent(): void
    {
        [$user, $conversation, , , , $draft] = $this->fixture();
        $uploads = 0;
        Http::fake(['graph.facebook.com/*/media' => function () use (&$uploads) {
            $uploads++;
            throw new ConnectionException('Upload timeout');
        }]);
        $message = $this->send($user, $conversation, $draft);
        $this->assertSame('failed', $message->delivery_status);
        $this->assertSame('media_upload_transport', $message->failure_code);
        $this->assertSame(1, $uploads);
    }

    public function test_message_timeout_is_unknown_and_never_retried(): void
    {
        [$user, $conversation, , , , $draft] = $this->fixture();
        $sends = 0;
        Http::fake(['graph.facebook.com/*/media' => Http::response(['id' => '98765']),
            'graph.facebook.com/*/messages' => function () use (&$sends) { $sends++; throw new ConnectionException('Message timeout'); }]);
        $requestId = (string) Str::uuid();
        $unknown = $this->send($user, $conversation, $draft, $requestId);
        $this->assertSame('unknown', $unknown->delivery_status);
        $this->assertSame('transport_unknown', $unknown->failure_code);
        $this->send($user, $conversation, $draft, $requestId);
        $this->assertSame(1, $sends);
    }

    public function test_attachment_caption_limit_is_checked_before_upload(): void
    {
        [$user, $conversation, , , , $draft] = $this->fixture();
        $draft->update(['body' => str_repeat('á', 1025)]);
        Http::fake();
        try {
            $this->send($user, $conversation, $draft);
            $this->fail('The caption must fit WhatsApp.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('body', $exception->errors());
        }
        Http::assertNothingSent();
        $this->assertNull($draft->fresh()->used_at);
    }
}
