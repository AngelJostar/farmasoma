<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HumanHandoffPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role, 'active' => true]);
    }

    private function conversation(): Conversation
    {
        $company = Company::create(['name' => 'Empresa de prueba '.fake()->unique()->numerify('########'), 'status' => 'active', 'ai_settings' => ['enabled' => true, 'attention_mode' => 'per_conversation']]);

        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Campaña Prueba', 'status' => 'active', 'ai_settings' => $company->ai_settings]);
        return Conversation::create(['campaign_id' => $campaign->id, 'company_id' => $company->id, 'contact_name' => '<Contacto>', 'wa_id' => '5215500000001', 'channel' => 'whatsapp', 'ai_mode' => 'supervised']);
    }

    private function pending(Conversation $conversation): Message
    {
        return $conversation->messages()->create(['direction' => 'in', 'body' => 'Quiero hablar con un asesor', 'sent_at' => now(), 'metadata' => ['retained' => 'value', 'handoff' => ['status' => 'pending', 'requested_at' => now()->toIso8601String(), 'revision' => 1, 'acknowledgement_request_id' => fake()->uuid()]]]);
    }

    public function test_pending_request_remains_visible_after_newer_messages_and_a_system_acknowledgement(): void
    {
        $conversation = $this->conversation();
        $request = $this->pending($conversation);
        $conversation->messages()->create(['direction' => 'in', 'body' => 'Gracias', 'sent_at' => now()]);
        $conversation->messages()->create(['direction' => 'out', 'body' => 'Solicitud recibida', 'author_type' => 'system', 'delivery_status' => 'delivered', 'sent_at' => now(), 'metadata' => ['handoff_source_message_id' => $request->id]]);
        $this->assertSame($request->id, $conversation->fresh()->pendingHumanRequest->id);
        $this->actingAs($this->user())->get(route('marketing.conversations', ['company_id' => $conversation->company_id, 'conversation' => $conversation->id]))
            ->assertOk()->assertSee('data-human-handoff', false)->assertSee('Atención humana pendiente')->assertSee('Solicitud de atención humana')
            ->assertSee('data-handoff-request-id="'.$request->id.'"', false)->assertSee('Sistema')->assertSee('&lt;Contacto&gt;', false);
        Http::assertNothingSent();
    }

    public function test_taking_conversation_resolves_only_its_pending_inbound_requests(): void
    {
        $conversation = $this->conversation();
        $first = $this->pending($conversation);
        $last = $this->pending($conversation);
        $other = $this->pending($this->conversation());
        $user = $this->user('asesor');
        $this->actingAs($user)->patchJson(route('marketing.conversations.agent', $conversation), ['action' => 'take'])
            ->assertOk()->assertJsonPath('assigned_to', $user->id)->assertJsonPath('mode', 'off');
        foreach ([$first, $last] as $source) {
            $metadata = $source->fresh()->metadata;
            $this->assertSame('taken', $metadata['handoff']['status']);
            $this->assertSame($user->id, $metadata['handoff']['resolved_by']);
            $this->assertNotEmpty($metadata['handoff']['resolved_at']);
            $this->assertSame('value', $metadata['retained']);
        }
        $this->assertSame('pending', $other->fresh()->metadata['handoff']['status']);
        $this->assertNull($conversation->fresh()->pendingHumanRequest);
        $this->get(route('marketing.conversations', ['company_id' => $conversation->company_id, 'conversation' => $conversation->id]))
            ->assertOk()->assertDontSee('data-human-handoff', false);
        Http::assertNothingSent();
    }

    public function test_mode_change_does_not_clear_human_request_or_assign_an_advisor(): void
    {
        $conversation = $this->conversation();
        $source = $this->pending($conversation);
        $this->actingAs($this->user())->patchJson(route('marketing.conversations.agent', $conversation), ['action' => 'pause'])->assertOk();
        $this->assertSame('pending', $source->fresh()->metadata['handoff']['status']);
        $this->assertNull($conversation->fresh()->assigned_to);
        Http::assertNothingSent();
    }

    public function test_viewer_sees_pending_status_without_actionable_controls_and_cannot_take_it(): void
    {
        $conversation = $this->conversation();
        $source = $this->pending($conversation);
        $this->actingAs($this->user('viewer'))->get(route('marketing.conversations', ['company_id' => $conversation->company_id, 'conversation' => $conversation->id]))
            ->assertOk()->assertSee('Atención humana pendiente')->assertDontSee('data-human-handoff', false);
        $this->patchJson(route('marketing.conversations.agent', $conversation), ['action' => 'take'])->assertForbidden();
        $this->assertSame('pending', $source->fresh()->metadata['handoff']['status']);
        $this->assertNull($conversation->fresh()->assigned_to);
        Http::assertNothingSent();
    }
}
