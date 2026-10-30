<?php

namespace Tests\Feature;

use App\Models\AutomaticReplyRun;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AutomaticConversationReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignAgentScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
        config(['ai.api_key' => 'test-key', 'whatsapp.access_token' => 'test-token',
            'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'farmasoma', 'whatsapp.api_version' => 'v26.0']);
    }

    private function settings(array $changes = []): array
    {
        return array_replace(['enabled' => true, 'name' => 'Agente de campaña', 'mode' => 'supervised',
            'attention_mode' => 'per_conversation', 'instructions' => 'Atiende con claridad.',
            'knowledge' => 'Información de esta campaña.', 'questions' => []], $changes);
    }

    private function company(): Company
    {
        return Company::create(['source_key' => 'farmasoma', 'name' => 'Farmasoma', 'status' => 'active',
            'ai_settings' => $this->settings(['knowledge' => 'Configuración antigua de empresa'])]);
    }

    private function campaign(Company $company, array $settings = []): Campaign
    {
        return Campaign::create(['company_id' => $company->id, 'name' => fake()->unique()->sentence(2),
            'status' => 'active', 'ai_settings' => $this->settings($settings)]);
    }

    private function conversation(Company $company, ?Campaign $campaign, array $changes = []): Conversation
    {
        return Conversation::create(array_replace(['company_id' => $company->id, 'campaign_id' => $campaign?->id,
            'channel' => 'whatsapp', 'wa_id' => (string) random_int(525500000000, 525599999999999),
            'phone_number_id' => '123456', 'ai_mode' => 'supervised', 'ai_paused' => false], $changes));
    }

    private function manager(): User
    {
        return User::factory()->create(['role' => 'admin', 'active' => true]);
    }

    public function test_agent_requires_a_campaign_owned_by_the_same_company(): void
    {
        $company = $this->company();
        $other = Company::create(['name' => 'Empresa ajena', 'status' => 'active']);
        foreach ([null, $this->campaign($other)] as $campaign) {
            $conversation = $this->conversation($company, $campaign, ['ai_mode' => 'automatic']);
            $this->assertSame([], $conversation->agentSettings());
            $this->assertSame('off', $conversation->aiMode());
            $this->actingAs($this->manager())->patchJson(route('marketing.conversations.agent', $conversation),
                ['mode' => 'automatic'])->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    public function test_saving_an_agent_only_changes_its_campaign_and_conversations(): void
    {
        $company = $this->company();
        $originalCompanySettings = $company->ai_settings;
        $campaign = $this->campaign($company);
        $otherCampaign = $this->campaign($company);
        $selected = $this->conversation($company, $campaign);
        $other = $this->conversation($company, $otherCampaign);
        $unattributed = $this->conversation($company, null);
        $question = ['id' => 'inicio', 'name' => 'Inicio', 'body' => '¿En qué podemos ayudarte?', 'enabled' => true,
            'trigger' => 'first_message', 'condition' => '',
            'buttons' => [['id' => 'asesor', 'title' => 'Hablar con asesor', 'action' => 'handoff']]];
        $this->actingAs($this->manager())->patchJson(route('marketing.campaigns.agent.update', $campaign),
            $this->settings(['name' => 'Solo esta campaña', 'questions_json' => json_encode([$question])]))
            ->assertOk()->assertJsonPath('campaign_id', $campaign->id)->assertJsonPath('questions.0.id', 'inicio')
            ->assertJsonCount(1, 'conversation_modes');
        $this->assertSame('Solo esta campaña', $campaign->fresh()->ai_settings['name']);
        $this->assertEquals($this->settings(), $otherCampaign->fresh()->ai_settings);
        $this->assertEquals($originalCompanySettings, $company->fresh()->ai_settings);
        $this->assertSame(1, $selected->fresh()->ai_revision);
        $this->assertSame(0, $other->fresh()->ai_revision);
        $this->assertSame(0, $unattributed->fresh()->ai_revision);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_legacy_company_endpoint_requires_selecting_a_campaign(): void
    {
        $company = $this->company();
        $before = $company->ai_settings;
        $this->actingAs($this->manager())->patchJson(route('marketing.companies.agent.update', $company),
            $this->settings(['name' => 'No debe guardarse']))->assertConflict();
        $this->assertEquals($before, $company->fresh()->ai_settings);
    }

    public function test_campaign_mode_changes_preserve_handoff_off_assignment_and_opt_out(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $regular = $this->conversation($company, $campaign);
        $off = $this->conversation($company, $campaign, ['ai_mode' => 'off', 'ai_paused' => true]);
        $optedOut = $this->conversation($company, $campaign, ['marketing_opted_out_at' => now()]);
        $human = $this->conversation($company, $campaign);
        $human->messages()->create(['direction' => 'in', 'body' => 'Asesor', 'sent_at' => now(),
            'metadata' => ['handoff' => ['status' => 'pending', 'requested_at' => now()->toIso8601String()]]]);
        $assigned = $this->conversation($company, $campaign, ['assigned_to' => $this->manager()->id]);
        $actor = $this->manager();
        $this->actingAs($actor)->patchJson(route('marketing.campaigns.agent.update', $campaign),
            $this->settings(['attention_mode' => 'automatic']))->assertOk();
        $this->assertSame('automatic', $regular->fresh()->aiMode());
        $this->assertSame($actor->id, $regular->fresh()->ai_activated_by);
        $this->assertSame('supervised', $human->fresh()->aiMode());
        foreach ([$off, $optedOut, $assigned] as $conversation) {
            $this->assertSame('off', $conversation->fresh()->aiMode());
            $this->assertTrue($conversation->fresh()->ai_paused);
        }
        $this->patchJson(route('marketing.campaigns.agent.update', $campaign),
            $this->settings(['attention_mode' => 'supervised']))->assertOk();
        foreach ([$off, $optedOut, $assigned] as $conversation) {
            $this->assertSame('off', $conversation->fresh()->ai_mode);
        }
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_ordinary_settings_save_keeps_manual_mode_exceptions(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company, ['attention_mode' => 'automatic']);
        $conversation = $this->conversation($company, $campaign);
        $off = $this->conversation($company, $campaign, ['ai_mode' => 'off', 'ai_paused' => true]);
        $this->actingAs($this->manager())->patchJson(route('marketing.campaigns.agent.update', $campaign),
            $this->settings(['attention_mode' => 'automatic', 'instructions' => 'Instrucciones actualizadas']))->assertOk();
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertSame('off', $off->fresh()->ai_mode);
        $this->assertSame(1, $conversation->fresh()->ai_revision);
    }

    public function test_opted_out_contact_cannot_be_reactivated_from_conversation_control(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $conversation = $this->conversation($company, $campaign, ['ai_mode' => 'off', 'ai_paused' => true, 'marketing_opted_out_at' => now()]);
        $this->actingAs($this->manager());
        foreach (['automatic', 'supervised'] as $mode) {
            $this->patchJson(route('marketing.conversations.agent', $conversation), ['mode' => $mode])
                ->assertUnprocessable()->assertJsonValidationErrors('mode');
        }
        $this->assertSame(0, $conversation->fresh()->ai_revision);
        $this->assertSame('off', $conversation->fresh()->aiMode());
    }

    public function test_campaign_reassignment_cancels_queued_reply_even_with_identical_settings(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $otherCampaign = $this->campaign($company);
        $actor = $this->manager();
        $conversation = $this->conversation($company, $campaign, ['ai_mode' => 'automatic', 'ai_activated_by' => $actor->id,
            'ai_revision' => 1, 'ai_mode_changed_at' => now()->subMinute(), 'ai_after_message_id' => 0]);
        $source = $conversation->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Hola',
            'provider_id' => 'wamid.campaign-change', 'sent_at' => now(), 'received_at' => now()]);
        app(AutomaticConversationReply::class)->enqueue($source, $conversation, $company);
        $run = AutomaticReplyRun::sole();
        $conversation->update(['campaign_id' => $otherCampaign->id]);
        app(AutomaticConversationReply::class)->process($run->id);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame('conversation_changed', $run->fresh()->failure_code);
        Http::assertNothingSent();
    }

    public function test_malformed_question_does_not_overwrite_campaign_settings(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $this->actingAs($this->manager())->patchJson(route('marketing.campaigns.agent.update', $campaign),
            $this->settings(['questions_json' => json_encode([['id' => 'invalid', 'name' => 'Inválida',
                'body' => 'Selecciona', 'enabled' => true, 'trigger' => 'ai', 'condition' => 'Al iniciar', 'buttons' => []]])]))
            ->assertUnprocessable();
        $this->assertEquals($this->settings(), $campaign->fresh()->ai_settings);
    }
}