<?php

namespace Tests\Feature;

use App\Jobs\SendAutomaticConversationReply;
use App\Models\Company;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyAttentionModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(20, 0));
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
        config([
            'ai.api_key' => 'sk-test-not-real',
            'whatsapp.app_id' => 'test-app', 'whatsapp.verify_token' => 'test-verify',
            'whatsapp.access_token' => 'test-token', 'whatsapp.app_secret' => 'test-secret',
            'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'farmasoma', 'whatsapp.default_campaign_key' => null,
            'whatsapp.api_version' => 'v26.0',
        ]);
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role, 'active' => true]);
    }

    private function company(array $settings = []): Company
    {
        return Company::create(['source_key' => 'farmasoma', 'name' => 'Farmasoma', 'status' => 'active',
            'ai_settings' => array_replace(['enabled' => true, 'mode' => 'supervised', 'name' => 'Asistente', 'instructions' => '', 'knowledge' => 'Horario aprobado', 'questions' => []], $settings)]);
    }

    private function campaign(Company $company): Campaign
    {
        return Campaign::firstOrCreate(['company_id' => $company->id, 'name' => 'Campaña Prueba'], ['source_key' => 'test-campaign-'.$company->id, 'status' => 'active', 'ai_settings' => $company->ai_settings]);
    }

    private function conversation(Company $company, array $changes = []): Conversation
    {
        return Conversation::create(array_replace([
            'company_id' => $company->id, 'campaign_id' => $this->campaign($company)->id, 'channel' => 'whatsapp', 'phone_number_id' => '123456',
            'wa_id' => (string) random_int(525500000000, 525599999999), 'contact_name' => 'Prueba',
            'ai_mode' => 'supervised', 'ai_paused' => false,
        ], $changes));
    }

    private function incoming(Conversation $conversation): Message
    {
        return $conversation->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Mensaje anterior',
            'provider_id' => 'wamid.'.Str::uuid(), 'sent_at' => now()->subDays(2), 'received_at' => now()->subDays(2)]);
    }

    private function updateCampaign(Company $company, string $mode, array $extra = [])
    {
        return $this->patchJson(route('marketing.campaigns.agent.update', $this->campaign($company)), array_replace([
            'enabled' => true, 'mode' => 'supervised', 'attention_mode' => $mode,
            'name' => 'Asistente', 'instructions' => 'Responde con claridad.', 'knowledge' => 'Horario aprobado',
        ], $extra));
    }

    private function assertNoSendOrJob(): void
    {
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        $this->assertDatabaseCount('ai_reply_drafts', 0);
    }

    private function receiveNew(string $sender, ?int $timestamp = null)
    {
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'],
            'messages' => [['id' => 'wamid.'.Str::uuid(), 'from' => $sender, 'timestamp' => (string) ($timestamp ?? now()->timestamp), 'type' => 'text', 'text' => ['body' => '¿Cuál es su horario?']]],
        ]]]]]];
        $campaign = Campaign::where('company_id', Company::where('source_key', 'farmasoma')->value('id'))->first();
        config(['whatsapp.default_campaign_key' => $campaign?->source_key]);
        $json = json_encode($payload);
        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'test-secret')], $json);
    }

    public function test_legacy_settings_default_to_per_conversation_without_reinterpreting_supervised(): void
    {
        $company = $this->company();
        $automatic = $this->conversation($company, ['ai_mode' => 'automatic']);
        $this->assertSame('per_conversation', $this->campaign($company)->aiAttentionMode());
        $this->assertSame('automatic', $automatic->aiMode());
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'per_conversation')->assertOk()->assertJsonPath('attention_mode', 'per_conversation');
        $this->assertSame('automatic', $automatic->fresh()->ai_mode);
        $this->assertNoSendOrJob();
    }

    public function test_campaign_automatic_records_current_admin_and_scoped_cutoff_without_replying_to_history(): void
    {
        $company = $this->company();
        $one = $this->conversation($company);
        $first = $this->incoming($one);
        $two = $this->conversation($company, ['ai_mode' => 'off', 'ai_paused' => true]);
        $second = $this->incoming($two);
        $otherCompany = Company::create(['name' => 'Otra empresa', 'status' => 'active', 'ai_settings' => ['enabled' => true]]);
        $other = $this->conversation($otherCompany);
        $admin = $this->user();
        $spoof = $this->user();
        $this->actingAs($admin);
        $this->updateCampaign($company, 'automatic', ['attention_activated_by' => $spoof->id, 'ai_activated_by' => $spoof->id, 'ai_after_message_id' => 0])
            ->assertOk()->assertJsonPath('attention_mode', 'automatic')->assertJsonPath('conversation_modes.'.$one->id.'.mode', 'automatic');
        $this->assertSame($admin->id, (int) $this->campaign($company)->fresh()->ai_settings['attention_activated_by']);
        foreach ([[$one, $first]] as [$conversation, $source]) {
            $current = $conversation->fresh();
            $this->assertSame('automatic', $current->ai_mode);
            $this->assertFalse($current->ai_paused);
            $this->assertSame($admin->id, (int) $current->ai_activated_by);
            $this->assertSame($source->id, (int) $current->ai_after_message_id);
            $this->assertTrue($current->ai_mode_changed_at->equalTo(now()));
            $this->assertSame(1, $current->ai_revision);
        }
        $this->assertSame('off', $two->fresh()->ai_mode);
        $this->assertTrue($two->fresh()->ai_paused);
        $this->assertNull($two->fresh()->ai_activated_by);
        $this->assertSame($second->id, (int) $two->fresh()->ai_after_message_id);
        $this->assertSame(1, $two->fresh()->ai_revision);
        $this->assertSame('supervised', $other->fresh()->ai_mode);
        $this->assertSame(0, $other->fresh()->ai_revision);
        $this->assertNoSendOrJob();
    }

    public function test_campaign_automatic_does_not_enable_unrelated_channels_or_invalid_recipients(): void
    {
        $company = $this->company();
        $valid = $this->conversation($company);
        $wrongChannel = $this->conversation($company, ['channel' => 'email']);
        $wrongPhone = $this->conversation($company, ['phone_number_id' => '999999']);
        $badRecipient = $this->conversation($company, ['wa_id' => 'not-a-phone']);
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->assertSame('automatic', $valid->fresh()->ai_mode);
        foreach ([$wrongChannel, $wrongPhone, $badRecipient] as $excluded) {
            $this->assertSame('off', $excluded->fresh()->ai_mode);
            $this->assertTrue($excluded->fresh()->ai_paused);
            $this->assertNull($excluded->fresh()->ai_activated_by);
        }
        $this->assertNoSendOrJob();
    }

    public function test_campaign_supervised_and_off_apply_to_existing_conversations(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company, ['ai_mode' => 'automatic', 'ai_activated_by' => $this->user()->id]);
        $this->actingAs($this->user());
        foreach (['supervised', 'off'] as $mode) {
            $this->updateCampaign($company, $mode)->assertOk()->assertJsonPath('conversation_modes.'.$conversation->id.'.mode', $mode);
            $this->assertSame($mode, $conversation->fresh()->ai_mode);
            $this->assertSame($mode === 'off', $conversation->fresh()->ai_paused);
            $this->assertNull($conversation->fresh()->ai_activated_by);
        }
        $this->assertNoSendOrJob();
    }

    public function test_per_conversation_restores_individual_control_and_preserves_current_states(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->updateCampaign($company, 'per_conversation')->assertOk();
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['mode' => 'off'])->assertOk();
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertNoSendOrJob();
    }

    public function test_campaign_policy_blocks_individual_mode_changes_but_allows_take_and_preserves_pause_on_same_mode_save(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        $admin = $this->user();
        $this->actingAs($admin);
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['mode' => 'supervised'])->assertUnprocessable();
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['action' => 'take'])->assertOk()->assertJsonPath('mode', 'off');
        $this->updateCampaign($company, 'automatic', ['instructions' => 'Nueva instrucción comercial.'])->assertOk();
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertTrue($conversation->fresh()->ai_paused);
        $this->assertSame($admin->id, $conversation->fresh()->assigned_to);
        $this->assertNoSendOrJob();
    }

    public function test_campaign_reenable_preserves_off_until_explicit_conversation_activation(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->updateCampaign($company, 'automatic', ['enabled' => false])->assertOk();
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertNull($conversation->fresh()->ai_activated_by);
        $this->updateCampaign($company, 'automatic', ['enabled' => true])->assertOk();
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertTrue($conversation->fresh()->ai_paused);
        $this->assertNull($conversation->fresh()->ai_activated_by);
        $this->updateCampaign($company, 'per_conversation')->assertOk();
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['mode' => 'automatic'])->assertOk();
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        $this->assertFalse($conversation->fresh()->ai_paused);
        $this->assertNoSendOrJob();
    }

    public static function inheritedModes(): array
    {
        return [['automatic', 'automatic'], ['supervised', 'supervised'], ['off', 'off'], ['per_conversation', 'supervised']];
    }

    #[DataProvider('inheritedModes')]
    public function test_new_conversation_inherits_attributed_campaign_mode_and_only_automatic_queues(string $companyMode, string $expected): void
    {
        $company = $this->company();
        $admin = $this->user();
        $this->actingAs($admin);
        $this->updateCampaign($company, $companyMode)->assertOk();
        $this->travel(2)->seconds();
        $this->receiveNew('525511112222', now()->subSecond()->timestamp)->assertOk()->assertJsonPath('received', 1);
        $conversation = Conversation::where('company_id', $company->id)->sole();
        $this->assertSame($expected, $conversation->ai_mode);
        $this->assertSame($expected === 'off', $conversation->ai_paused);
        if ($expected === 'automatic') {
            $this->assertSame($admin->id, (int) $conversation->ai_activated_by);
            Queue::assertPushed(SendAutomaticConversationReply::class, 1);
            $this->assertDatabaseCount('automatic_reply_runs', 1);
        } else {
            Queue::assertNothingPushed();
            $this->assertDatabaseCount('automatic_reply_runs', 0);
        }
        Http::assertNothingSent();
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
    }

    public function test_unsupported_new_recipient_does_not_inherit_automatic(): void
    {
        $company = $this->company();
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->travel(2)->seconds();
        $this->receiveNew('test.user.id')->assertOk()->assertJsonPath('received', 1);
        $this->assertSame('off', Conversation::sole()->ai_mode);
        $this->assertTrue(Conversation::sole()->ai_paused);
        $this->assertNoSendOrJob();
    }

    public function test_old_settings_form_without_attention_mode_preserves_the_selected_campaign_mode(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        $admin = $this->user();
        $this->actingAs($admin);
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->patchJson(route('marketing.campaigns.agent.update', $this->campaign($company)), [
            'enabled' => true, 'mode' => 'supervised', 'name' => 'Nombre actualizado', 'instructions' => '', 'knowledge' => 'Horario aprobado',
        ])->assertOk()->assertJsonPath('attention_mode', 'automatic');
        $this->assertSame('automatic', $this->campaign($company)->fresh()->aiAttentionMode());
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        $this->assertSame($admin->id, (int) $conversation->fresh()->ai_activated_by);
        $this->assertNoSendOrJob();
    }

    public function test_new_incoming_does_not_rearm_campaign_automatic_after_human_take(): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['action' => 'take'])->assertOk();
        $this->travel(2)->seconds();
        $this->receiveNew($conversation->wa_id)->assertOk()->assertJsonPath('received', 1);
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertTrue($conversation->fresh()->ai_paused);
        $this->assertNoSendOrJob();
    }

    public function test_delayed_old_message_creates_no_automatic_reply_under_campaign_policy(): void
    {
        $company = $this->company();
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertOk();
        $this->receiveNew('525511112222', now()->subHour()->timestamp)->assertOk();
        $this->assertDatabaseCount('automatic_reply_runs', 0);
        $this->assertNoSendOrJob();
    }

    public function test_campaign_disabled_new_conversations_remain_off_without_generation(): void
    {
        $company = $this->company();
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic', ['enabled' => false])->assertOk();
        $this->receiveNew('525511112222')->assertOk();
        $this->assertSame('off', Conversation::sole()->aiMode());
        $this->assertNoSendOrJob();
    }

    public function test_only_managers_may_set_campaign_attention_mode(): void
    {
        $company = $this->company();
        foreach (['asesor', 'viewer'] as $role) {
            $this->actingAs($this->user($role));
            $this->updateCampaign($company, 'automatic')->assertForbidden();
        }
        $this->assertSame('per_conversation', $this->campaign($company)->fresh()->aiAttentionMode());
        $this->assertNoSendOrJob();
    }

    public function test_invalid_attention_mode_is_rejected_and_no_client_actor_is_saved(): void
    {
        $company = $this->company();
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'unrestricted')->assertUnprocessable()->assertJsonValidationErrors('attention_mode');
        $this->assertSame('per_conversation', $this->campaign($company)->fresh()->aiAttentionMode());
        $this->assertNoSendOrJob();
    }

    public static function missingConfiguration(): array
    {
        return [['ai.api_key'], ['whatsapp.access_token'], ['whatsapp.phone_number_id'], ['whatsapp.company_key'], ['queue.connections.database.driver'], ['inactive company']];
    }

    #[DataProvider('missingConfiguration')]
    public function test_automatic_campaign_policy_requires_valid_configuration(string $setting): void
    {
        $company = $this->company();
        $conversation = $this->conversation($company);
        if ($setting === 'inactive company') {
            $company->update(['status' => 'inactive']);
        } else {
            config([$setting => null]);
        }
        $this->actingAs($this->user());
        $this->updateCampaign($company, 'automatic')->assertUnprocessable()->assertJsonValidationErrors('attention_mode');
        $this->assertSame('per_conversation', $this->campaign($company)->fresh()->aiAttentionMode());
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertNoSendOrJob();
    }
}
