<?php

namespace Tests\Feature;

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

class ConversationModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
        config([
            'ai.api_key' => 'sk-test-no-real-key',
            'whatsapp.access_token' => 'test-no-real-token',
            'whatsapp.phone_number_id' => '123456',
            'whatsapp.waba_id' => '987654',
            'whatsapp.company_key' => 'farmasoma',
            'whatsapp.api_version' => 'v26.0',
        ]);
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role, 'active' => true]);
    }

    private function conversation(array $changes = []): Conversation
    {
        $company = Company::firstOrCreate(['source_key' => 'farmasoma'], [
            'name' => 'Farmasoma', 'status' => 'active',
            'ai_settings' => ['enabled' => true, 'mode' => 'supervised', 'name' => 'Asistente', 'instructions' => '', 'knowledge' => ''],
        ]);

        $campaign = Campaign::firstOrCreate(['company_id' => $company->id, 'name' => 'Campaña Prueba'], ['status' => 'active', 'ai_settings' => $company->ai_settings]);
        return Conversation::create(array_replace([
            'company_id' => $company->id, 'campaign_id' => $campaign->id, 'channel' => 'whatsapp', 'phone_number_id' => '123456',
            'wa_id' => '525512345678', 'contact_name' => 'Contacto',
        ], $changes));
    }

    private function incoming(Conversation $conversation): Message
    {
        return $conversation->messages()->create([
            'direction' => 'in', 'type' => 'text', 'body' => 'Mensaje anterior',
            'sent_at' => now()->subDays(2), 'received_at' => now()->subDays(2),
        ]);
    }

    private function endpoint(Conversation $conversation): string
    {
        return route('marketing.conversations.agent', $conversation);
    }

    private function assertNoProviderOrJobs(): void
    {
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('ai_reply_drafts', 0);
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
    }

    public function test_automatic_activation_records_actor_and_local_cutoff_without_replying_to_old_messages(): void
    {
        $conversation = $this->conversation();
        $source = $this->incoming($conversation);
        $other = $this->conversation(['wa_id' => '525598765432']);
        $this->incoming($other);
        $actor = $this->user();
        $foreignActor = $this->user();

        $this->actingAs($actor)->patchJson($this->endpoint($conversation), [
            'mode' => 'automatic', 'ai_activated_by' => $foreignActor->id, 'ai_after_message_id' => 0,
        ])->assertOk()->assertJsonPath('mode', 'automatic')->assertJsonPath('paused', false);

        $current = $conversation->fresh();
        $this->assertSame('automatic', $current->ai_mode);
        $this->assertSame($actor->id, (int) $current->ai_activated_by);
        $this->assertSame($source->id, (int) $current->ai_after_message_id);
        $this->assertSame(1, $current->ai_revision);
        $this->assertSame('supervised', $other->fresh()->ai_mode);
        $this->assertNoProviderOrJobs();
    }

    public function test_modes_can_be_changed_per_conversation_and_resume_never_reactivates_automatic(): void
    {
        $conversation = $this->conversation();
        $this->actingAs($this->user());
        foreach (['automatic', 'off', 'supervised'] as $mode) {
            $this->patchJson($this->endpoint($conversation), ['mode' => $mode])->assertOk()
                ->assertJsonPath('mode', $mode)->assertJsonPath('paused', $mode === 'off');
        }
        $this->patchJson($this->endpoint($conversation), ['action' => 'pause'])->assertOk()->assertJsonPath('mode', 'off');
        $this->patchJson($this->endpoint($conversation), ['action' => 'resume'])->assertOk()->assertJsonPath('mode', 'supervised');
        $this->assertSame(5, $conversation->fresh()->ai_revision);
        $this->assertNoProviderOrJobs();
    }

    public function test_taking_conversation_disables_automatic_and_assigns_the_advisor(): void
    {
        $conversation = $this->conversation();
        $advisor = $this->user('asesor');
        $this->actingAs($advisor)->patchJson($this->endpoint($conversation), ['mode' => 'automatic'])->assertOk();
        $this->patchJson($this->endpoint($conversation), ['action' => 'take'])->assertOk()
            ->assertJsonPath('mode', 'off')->assertJsonPath('paused', true);
        $this->assertSame($advisor->id, $conversation->fresh()->assigned_to);
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertNoProviderOrJobs();
    }

    public static function invalidControls(): array
    {
        return [
            'missing' => [[]],
            'unknown mode' => [['mode' => 'autonomous']],
            'mixed commands' => [['mode' => 'automatic', 'action' => 'pause']],
            'null mode' => [['mode' => null]],
            'legacy automatic action' => [['action' => 'automatic']],
        ];
    }

    #[DataProvider('invalidControls')]
    public function test_invalid_or_ambiguous_controls_are_rejected_without_state_changes(array $payload): void
    {
        $conversation = $this->conversation();
        $this->actingAs($this->user())->patchJson($this->endpoint($conversation), $payload)->assertUnprocessable();
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertSame(0, $conversation->fresh()->ai_revision);
        $this->assertNoProviderOrJobs();
    }

    public function test_viewer_other_advisor_and_inactive_account_cannot_change_modes(): void
    {
        $owner = $this->user('asesor');
        $conversation = $this->conversation(['assigned_to' => $owner->id]);
        foreach ([$this->user('viewer'), $this->user('asesor')] as $denied) {
            foreach (['automatic', 'off', 'supervised'] as $mode) {
                $this->actingAs($denied)->patchJson($this->endpoint($conversation), ['mode' => $mode])->assertForbidden();
            }
        }
        $inactive = $this->user();
        $inactive->update(['active' => false]);
        $this->actingAs($inactive)->patchJson($this->endpoint($conversation), ['mode' => 'automatic'])->assertRedirect(route('home', ['login' => 1]));
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertNoProviderOrJobs();
    }

    public function test_inactive_company_cannot_enable_automatic(): void
    {
        $conversation = $this->conversation();
        $conversation->company->update(['status' => 'inactive']);
        $this->actingAs($this->user())->patchJson($this->endpoint($conversation), ['mode' => 'automatic'])->assertForbidden();
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertNoProviderOrJobs();
    }

    public static function missingPrerequisites(): array
    {
        return [['ai.api_key'], ['whatsapp.access_token'], ['whatsapp.phone_number_id'], ['company disabled'], ['wrong company'], ['wrong phone'], ['wrong channel'], ['invalid version']];
    }

    #[DataProvider('missingPrerequisites')]
    public function test_automatic_requires_agent_and_matching_provider_configuration(string $missing): void
    {
        $conversation = $this->conversation();
        if ($missing === 'company disabled') {
            $conversation->campaign->update(['ai_settings' => ['enabled' => false]]);
        } elseif ($missing === 'wrong company') {
            config(['whatsapp.company_key' => 'another-company']);
        } elseif ($missing === 'wrong phone') {
            $conversation->update(['phone_number_id' => '999999']);
        } elseif ($missing === 'wrong channel') {
            $conversation->update(['channel' => 'email']);
        } elseif ($missing === 'invalid version') {
            config(['whatsapp.api_version' => 'v26.0/untrusted']);
        } else {
            config([$missing => null]);
        }
        $this->actingAs($this->user())->patchJson($this->endpoint($conversation), ['mode' => 'automatic'])->assertUnprocessable();
        $this->assertSame('supervised', $conversation->fresh()->ai_mode);
        $this->assertSame(0, $conversation->fresh()->ai_revision);
        $this->assertNoProviderOrJobs();
    }

    public function test_supervised_cannot_enable_a_company_agent_that_is_disabled(): void
    {
        $conversation = $this->conversation(['ai_mode' => 'off', 'ai_paused' => true]);
        $conversation->campaign->update(['ai_settings' => ['enabled' => false]]);
        $this->actingAs($this->user())->patchJson($this->endpoint($conversation), ['mode' => 'supervised'])
            ->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->assertSame('off', $conversation->fresh()->ai_mode);
        $this->assertNoProviderOrJobs();
    }

    public function test_off_is_available_when_ai_configuration_is_missing(): void
    {
        $conversation = $this->conversation();
        config(['ai.api_key' => null, 'whatsapp.access_token' => null]);
        $conversation->campaign->update(['ai_settings' => ['enabled' => false]]);
        $this->actingAs($this->user())->patchJson($this->endpoint($conversation), ['mode' => 'off'])->assertOk()
            ->assertJsonPath('mode', 'off')->assertJsonPath('paused', true);
        $this->assertNoProviderOrJobs();
    }

    public function test_manual_draft_cannot_bypass_off_or_automatic_mode(): void
    {
        $conversation = $this->conversation();
        $this->incoming($conversation);
        $this->actingAs($this->user());
        foreach (['off', 'automatic'] as $mode) {
            $this->patchJson($this->endpoint($conversation), ['mode' => $mode])->assertOk();
            $this->postJson(route('marketing.conversations.ai-draft', $conversation))->assertConflict();
        }
        $this->assertNoProviderOrJobs();
    }
}