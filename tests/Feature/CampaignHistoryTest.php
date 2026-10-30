<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AiReplyDraft;
use App\Models\AutomaticReplyRun;
use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\AutomaticConversationReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 28)->setTime(12, 0));
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
        config(['ai.api_key' => 'fake-test-key', 'whatsapp.access_token' => 'fake-test-token',
            'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'campaign-history-tests', 'whatsapp.api_version' => 'v26.0']);
    }

    public function test_current_campaign_list_and_selector_exclude_finished_campaigns_and_other_companies(): void
    {
        $company = $this->company();
        $current = collect(['active', 'paused', 'draft'])->map(fn ($status) => $this->campaign($company, $status));
        $ended = $this->campaign($company, 'ended');
        $foreign = $this->campaign($this->company('Otra empresa'), 'active');

        $response = $this->actingAs($this->manager())->get($this->listingUrl($company))->assertOk()
            ->assertViewIs('marketing.campaigns')->assertViewHas('history', false);
        $this->assertEqualsCanonicalizing($current->pluck('id')->all(), $response->viewData('items')->getCollection()->modelKeys());
        $this->assertEqualsCanonicalizing($current->pluck('id')->all(), $response->viewData('campaigns')->modelKeys());
        $response->assertDontSee($ended->name)->assertDontSee($foreign->name);
        Http::assertNothingSent();
    }

    public function test_history_has_only_finished_campaigns_with_company_search_and_campaign_filters(): void
    {
        $company = $this->company();
        $first = $this->campaign($company, 'ended', ['name' => 'Historia Alfa']);
        $second = $this->campaign($company, 'ended', ['name' => 'Historia Beta']);
        $active = $this->campaign($company, 'active');
        $foreign = $this->campaign($this->company('Otra empresa'), 'ended');
        $this->actingAs($this->manager());

        $response = $this->get($this->listingUrl($company, true))->assertOk()->assertViewHas('history', true);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $response->viewData('items')->getCollection()->modelKeys());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $response->viewData('campaigns')->modelKeys());
        $response->assertDontSee($active->name)->assertDontSee($foreign->name);

        $searched = $this->get($this->listingUrl($company, true, ['q' => 'Alfa']))->assertOk();
        $this->assertSame([$first->id], $searched->viewData('items')->getCollection()->modelKeys());
        $selected = $this->get($this->listingUrl($company, true, ['campaign_id' => $second->id]))->assertOk();
        $this->assertSame([$second->id], $selected->viewData('items')->getCollection()->modelKeys());
        $this->assertSame($second->id, $selected->viewData('campaign')->id);

        $all = $this->get(route('marketing.campaigns.history', ['company_id' => 'all', 'campaign_id' => 'all']))->assertOk();
        $this->assertEqualsCanonicalizing([$first->id, $second->id, $foreign->id], $all->viewData('items')->getCollection()->modelKeys());
        Http::assertNothingSent();
    }

    public function test_switching_lists_resets_an_incompatible_selected_campaign_including_session_state(): void
    {
        $company = $this->company();
        $active = $this->campaign($company, 'active');
        $ended = $this->campaign($company, 'ended');
        $this->actingAs($this->manager());

        $current = $this->withSession(['company_id' => $company->id, 'campaign_id' => $ended->id])
            ->get(route('marketing.campaigns.index'))->assertOk()->assertViewHas('campaign', null)
            ->assertSessionHas('campaign_id', 'all');
        $this->assertSame([$active->id], $current->viewData('items')->getCollection()->modelKeys());
        $history = $this->get($this->listingUrl($company, true, ['campaign_id' => $active->id]))
            ->assertOk()->assertViewHas('campaign', null)->assertSessionHas('campaign_id', 'all');
        $this->assertSame([$ended->id], $history->viewData('items')->getCollection()->modelKeys());
    }

    public function test_history_navigation_keeps_company_resets_campaign_and_preserves_access_to_historical_records(): void
    {
        $company = $this->company();
        $active = $this->campaign($company, 'active');
        $ended = $this->campaign($company, 'ended');
        Lead::create(['company_id' => $company->id, 'campaign_id' => $ended->id, 'name' => 'Contacto histórico', 'status' => 'nuevo']);
        $conversation = $this->conversation($ended, $this->manager());
        $this->actingAs($this->manager());

        $current = $this->get($this->listingUrl($company, false, ['campaign_id' => $active->id]))->assertOk();
        $this->assertHasLink($current, $this->listingUrl($company, true));
        $history = $this->get($this->listingUrl($company, true, ['campaign_id' => $ended->id]))->assertOk();
        $this->assertHasLink($history, $this->listingUrl($company));
        $scope = ['company_id' => $company->id, 'campaign_id' => $ended->id];
        $this->assertHasLink($history, route('marketing.leads.index', $scope));
        $this->assertHasLink($history, route('marketing.conversations', $scope));
        $this->get(route('marketing.leads.index', $scope))->assertOk()->assertSee('Contacto histórico')
            ->assertViewHas('campaign', fn ($value) => $value?->id === $ended->id);
        $this->get(route('marketing.conversations', $scope))->assertOk()
            ->assertViewHas('campaign', fn ($value) => $value?->id === $ended->id);
        $this->assertSame($ended->id, $conversation->fresh()->campaign_id);
        Http::assertNothingSent();
    }

    public function test_campaign_rows_show_active_in_green_and_every_inactive_state_in_red(): void
    {
        $company = $this->company();
        $campaigns = collect(['active', 'paused', 'draft', 'ended'])->mapWithKeys(fn ($status) => [$status => $this->campaign($company, $status)]);
        $this->actingAs($this->manager());
        foreach ([false, true] as $history) {
            $response = $this->get($this->listingUrl($company, $history))->assertOk();
            $xpath = $this->xpath($response);
            foreach ($campaigns as $status => $campaign) {
                if (($status === 'ended') !== $history) {
                    continue;
                }
                $color = $status === 'active' ? 'green' : 'red';
                $badges = $xpath->query('//table/tbody/tr[td[1]//strong[text()="'.$campaign->name.'"]]/td[5]//*[contains(concat(" ", normalize-space(@class), " "), " m-campaign-status ") and @data-campaign-status="'.$status.'"]');
                $this->assertSame(1, $badges->length, 'Expected '.$status.' campaign status in '.$color.'.');
            }
        }
    }

    public function test_only_active_managers_can_finish_campaigns_while_readers_can_consult_history(): void
    {
        $campaign = $this->campaign($this->company());
        $url = route('marketing.campaigns.finish', $campaign);
        $this->patchJson($url)->assertUnauthorized();
        foreach (['viewer', 'asesor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))
                ->patchJson($url)->assertForbidden();
            $this->get($this->listingUrl($campaign->company, true))->assertOk();
            $current = $this->get($this->listingUrl($campaign->company))->assertOk();
            $this->assertSame(0, $this->xpath($current)->query('//form[@action="'.$url.'"]')->length);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))
            ->patch($url)->assertRedirect(route('home', ['login' => 1]));
        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertDatabaseCount('activities', 0);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_finishing_is_idempotent_preserves_campaign_data_and_relations_and_only_invalidates_its_conversations(): void
    {
        $manager = $this->manager();
        $company = $this->company();
        $campaign = $this->campaign($company, 'active', ['end_date' => '2026-12-31', 'channels' => ['whatsapp', 'meta'],
            'meta_ad_ids' => ['111222333'], 'tags' => ['conservar'], 'description' => 'Descripción conservada']);
        $before = $campaign->fresh()->getAttributes();
        $lead = Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Contacto conservado', 'status' => 'nuevo']);
        $conversation = $this->conversation($campaign, $manager, ['lead_id' => $lead->id, 'ai_revision' => 7]);
        $message = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in', 'body' => 'Mensaje conservado', 'sent_at' => now()]);
        $resource = CampaignResource::create(['campaign_id' => $campaign->id, 'request_id' => (string) Str::uuid(),
            'name' => 'Archivo conservado', 'enabled' => true, 'original_name' => 'archivo.pdf', 'mime_type' => 'application/pdf',
            'size' => 10, 'path' => 'campaign-resources/'.$campaign->id.'/fixture.pdf', 'checksum' => str_repeat('a', 64)]);
        $otherCampaign = $this->campaign($company);
        $other = $this->conversation($otherCampaign, $manager, ['ai_revision' => 9]);
        $unassigned = Conversation::create(['company_id' => $company->id, 'campaign_id' => null, 'ai_revision' => 3]);
        $otherCompany = $this->conversation($this->campaign($this->company('Otra empresa')), $manager, ['ai_revision' => 4]);
        $this->actingAs($manager);

        $expectedRedirect = $this->listingUrl($company, true);
        $this->patch(route('marketing.campaigns.finish', $campaign))->assertRedirect($expectedRedirect)->assertSessionHasNoErrors();
        $this->patch(route('marketing.campaigns.finish', $campaign))->assertRedirect($expectedRedirect)->assertSessionHasNoErrors();

        $campaign->refresh();
        $this->assertSame('ended', $campaign->status);
        foreach (array_diff_key($before, array_flip(['status', 'updated_at'])) as $field => $value) {
            $this->assertSame($value, $campaign->getAttributes()[$field], 'Ending changed '.$field.'.');
        }
        $this->assertSame('2026-12-31', $campaign->end_date->format('Y-m-d'));
        $this->assertSame(8, $conversation->fresh()->ai_revision);
        $this->assertSame(9, $other->fresh()->ai_revision);
        $this->assertSame(3, $unassigned->fresh()->ai_revision);
        $this->assertSame(4, $otherCompany->fresh()->ai_revision);
        $this->assertSame($campaign->id, $lead->fresh()->campaign_id);
        $this->assertSame($campaign->id, $message->fresh()->campaign_id);
        $this->assertSame($campaign->id, $resource->fresh()->campaign_id);
        $this->assertNull($resource->fresh()->deleted_at);
        $this->assertSame(1, Activity::where('campaign_id', $campaign->id)->count());
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_finishing_prevents_a_prepared_draft_and_a_queued_automatic_reply_from_sending(): void
    {
        $manager = $this->manager();
        $campaign = $this->campaign($this->company());
        $conversation = $this->conversation($campaign, $manager);
        $source = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'provider_id' => 'wamid.draft-source', 'body' => 'Consulta de prueba', 'sent_at' => now()]);
        $draft = AiReplyDraft::create(['conversation_id' => $conversation->id, 'user_id' => $manager->id,
            'source_message_id' => $source->id, 'body' => 'Borrador previo', 'model' => 'test-model',
            'agent_snapshot' => ['campaign_id' => $campaign->id, 'settings' => $conversation->agentSettings(), 'revision' => $conversation->ai_revision]]);
        $automatic = $this->conversation($campaign, $manager, ['ai_mode' => 'automatic']);
        $automaticSource = $automatic->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'in',
            'provider_id' => 'wamid.automatic-source', 'body' => 'Otra consulta', 'sent_at' => now()]);
        $run = AutomaticReplyRun::create(['conversation_id' => $automatic->id, 'source_message_id' => $automaticSource->id,
            'user_id' => $manager->id, 'revision' => $automatic->ai_revision, 'assigned_to' => null,
            'settings_hash' => AutomaticConversationReply::settingsHash($campaign->company, $automatic),
            'request_id' => (string) Str::uuid(), 'status' => 'queued']);
        $this->actingAs($manager)->patch(route('marketing.campaigns.finish', $campaign))->assertRedirect();

        $result = $this->postJson(route('marketing.conversations.reply', $conversation), [
            'body' => $draft->body, 'draft_id' => $draft->id, 'request_id' => (string) Str::uuid(),
        ]);
        $this->assertContains($result->status(), [409, 422]);
        app(AutomaticConversationReply::class)->process($run->id);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertNull($run->fresh()->message_id);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('ai_reply_drafts', 1);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_finished_campaign_cannot_be_reactivated_by_toggle_and_has_no_finish_or_edit_controls(): void
    {
        $campaign = $this->campaign($this->company(), 'ended');
        $this->actingAs($this->manager())->patchJson(route('marketing.campaigns.toggle', $campaign))->assertUnprocessable();
        $response = $this->get($this->listingUrl($campaign->company, true))->assertOk();
        $xpath = $this->xpath($response);
        foreach (['toggle', 'finish'] as $action) {
            $this->assertSame(0, $xpath->query('//form[@action="'.route('marketing.campaigns.'.$action, $campaign).'"]')->length);
        }
        $this->assertSame(0, $xpath->query('//a[@href="'.route('marketing.campaigns.edit', $campaign).'"]')->length);
        $this->assertSame('ended', $campaign->fresh()->status);
        $this->assertDatabaseCount('activities', 0);
        Http::assertNothingSent();
    }

    public static function campaignStates(): array
    {
        return [['active'], ['paused'], ['draft'], ['ended']];
    }

    #[DataProvider('campaignStates')]
    public function test_finished_campaign_cannot_be_modified_or_reopened_through_update(string $newStatus): void
    {
        $campaign = $this->campaign($this->company(), 'ended');
        $before = $campaign->fresh()->getAttributes();
        $this->actingAs($this->manager())->putJson(route('marketing.campaigns.update', $campaign),
            $this->campaignData($campaign, ['status' => $newStatus, 'name' => 'Cambio rechazado']))->assertUnprocessable();
        $this->assertSame($before, $campaign->fresh()->getAttributes());
        $this->assertDatabaseCount('activities', 0);
        Http::assertNothingSent();
    }

    public function test_saving_ended_status_uses_the_same_invalidation_and_history_redirect(): void
    {
        $manager = $this->manager();
        $campaign = $this->campaign($this->company(), 'paused');
        $conversation = $this->conversation($campaign, $manager, ['ai_revision' => 5]);
        $other = $this->conversation($this->campaign($campaign->company), $manager, ['ai_revision' => 8]);
        $this->actingAs($manager)->putJson(route('marketing.campaigns.update', $campaign),
            $this->campaignData($campaign, ['status' => 'ended']))->assertOk()
            ->assertJsonPath('redirect', $this->listingUrl($campaign->company, true));

        $this->assertSame('ended', $campaign->fresh()->status);
        $this->assertSame(6, $conversation->fresh()->ai_revision);
        $this->assertSame(8, $other->fresh()->ai_revision);
        $this->assertSame('2026-12-31', $campaign->fresh()->end_date->format('Y-m-d'));
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_finished_campaign_cannot_enable_its_agent_or_reactivate_conversation_ai(): void
    {
        $manager = $this->manager();
        $campaign = $this->campaign($this->company(), 'ended');
        $settings = $campaign->ai_settings;
        $conversation = $this->conversation($campaign, $manager, ['ai_mode' => 'off', 'ai_paused' => true]);
        $this->actingAs($manager)->patchJson(route('marketing.campaigns.agent.update', $campaign), [
            'enabled' => true, 'name' => 'Agente de prueba', 'instructions' => 'Texto de prueba',
            'attention_mode' => 'per_conversation',
        ])->assertUnprocessable()->assertJsonValidationErrors('enabled');
        foreach (['supervised', 'automatic'] as $mode) {
            $this->patchJson(route('marketing.conversations.agent', $conversation), ['mode' => $mode])
                ->assertUnprocessable()->assertJsonValidationErrors('mode');
        }
        $this->assertSame($settings, $campaign->fresh()->ai_settings);
        $this->assertSame('off', $conversation->fresh()->aiMode());
        $this->assertSame(1, $conversation->fresh()->ai_revision);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_new_inbound_message_retains_finished_campaign_attribution_without_starting_its_automatic_agent(): void
    {
        $manager = $this->manager();
        $campaign = $this->campaign($this->company(), 'ended');
        $campaign->update(['ai_settings' => array_replace($campaign->ai_settings, [
            'attention_mode' => 'automatic', 'attention_activated_by' => $manager->id,
            'attention_mode_changed_at' => now()->subHour()->toIso8601String(),
        ])]);
        config(['whatsapp.app_id' => 'test-app', 'whatsapp.app_secret' => 'history-test-secret',
            'whatsapp.verify_token' => 'test-verify', 'whatsapp.default_campaign_key' => (string) $campaign->id]);
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
                'messages' => [['id' => 'wamid.finished-inbound', 'from' => '525512345678',
                    'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Consulta nueva de prueba']]],
            ]]],
        ]]];
        $json = json_encode($payload);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'history-test-secret')], $json)
            ->assertOk()->assertJsonPath('received', 1);

        $conversation = Conversation::sole();
        $message = Message::where('provider_id', 'wamid.finished-inbound')->sole();
        $this->assertSame($campaign->id, $conversation->campaign_id);
        $this->assertSame($campaign->id, $message->campaign_id);
        $this->assertSame('conversation', $message->attribution);
        $lead = Lead::sole();
        $this->assertSame('default', $lead->attribution);
        $this->assertSame($campaign->id, $lead->campaign_id);
        $this->assertSame('off', $conversation->ai_mode);
        $this->assertSame('off', $conversation->aiMode());
        $this->assertTrue($conversation->ai_paused);
        $this->assertNull($conversation->ai_activated_by);
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    private function manager(): User
    {
        return User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    private function company(string $name = 'Empresa de prueba'): Company
    {
        return Company::create(['name' => $name, 'status' => 'active',
            'source_key' => $name === 'Empresa de prueba' ? 'campaign-history-tests' : null]);
    }

    private function campaign(Company $company, string $status = 'active', array $changes = []): Campaign
    {
        return Campaign::create(array_replace([
            'company_id' => $company->id, 'name' => 'Campaña '.$status.' '.Str::uuid(),
            'channel' => 'whatsapp', 'status' => $status, 'budget' => '1234.50',
            'start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'objective' => 'Información de prueba',
            'ai_settings' => ['enabled' => true, 'attention_mode' => 'per_conversation',
                'instructions' => 'Responde las consultas de prueba.', 'knowledge' => 'Campaña de prueba.', 'questions' => []],
        ], $changes));
    }

    private function conversation(Campaign $campaign, User $manager, array $changes = []): Conversation
    {
        return Conversation::create(array_replace([
            'company_id' => $campaign->company_id, 'campaign_id' => $campaign->id,
            'channel' => 'whatsapp', 'wa_id' => (string) random_int(525500000000, 525599999999),
            'phone_number_id' => '123456', 'ai_mode' => 'supervised', 'ai_paused' => false,
            'ai_activated_by' => $manager->id, 'ai_revision' => 1, 'ai_after_message_id' => 0,
            'ai_mode_changed_at' => now()->subHour(),
        ], $changes));
    }

    private function campaignData(Campaign $campaign, array $changes = []): array
    {
        return array_replace([
            'company_id' => $campaign->company_id, 'name' => $campaign->name, 'channel' => $campaign->channel,
            'status' => $campaign->status, 'budget' => $campaign->budget, 'objective' => $campaign->objective,
            'start_date' => $campaign->start_date?->format('Y-m-d'), 'end_date' => $campaign->end_date?->format('Y-m-d'),
            'meta_ad_ids' => $campaign->meta_ad_ids ?? [],
        ], $changes);
    }

    private function listingUrl(Company $company, bool $history = false, array $changes = []): string
    {
        return route('marketing.campaigns.'.($history ? 'history' : 'index'),
            array_replace(['company_id' => $company->id, 'campaign_id' => 'all'], $changes));
    }

    private function xpath(TestResponse $response): \DOMXPath
    {
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        return new \DOMXPath($document);
    }

    private function assertHasLink(TestResponse $response, string $url): void
    {
        $this->assertGreaterThan(0, $this->xpath($response)->query('//a[@href="'.$url.'"]')->length, 'Missing link to '.$url);
    }
}
