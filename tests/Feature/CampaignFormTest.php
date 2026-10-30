<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignFormTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create(['username' => 'campaign-manager', 'role' => 'admin', 'active' => true]);
    }

    private function company(string $name = 'Farmasoma'): Company
    {
        return Company::create(['name' => $name, 'status' => 'active']);
    }

    private function campaignData(Company $company, array $overrides = []): array
    {
        return array_replace([
            'company_id' => $company->id, 'name' => 'Campaña de contacto', 'channel' => 'whatsapp',
            'status' => 'draft', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30',
            'budget' => '1250.50', 'objective' => 'Atender solicitudes de información',
            'meta_ad_ids' => '123456789,987654321',
        ], $overrides);
    }

    public function test_modal_creates_campaign_and_returns_redirect_with_all_fields_persisted(): void
    {
        $company = $this->company();
        $data = $this->campaignData($company, ['meta_ad_ids' => " 123456789,987654321\n123456789 "]);
        $response = $this->actingAs($this->manager())->postJson('/marketing/campaigns', $data)->assertCreated();

        $campaign = Campaign::firstOrFail();
        $response->assertExactJson(['redirect' => route('marketing.campaigns.index', ['company_id' => $company->id, 'campaign_id' => 'all'])]);
        $this->assertSame($company->id, $campaign->company_id);
        $this->assertSame($data['name'], $campaign->name);
        $this->assertSame('whatsapp', $campaign->channel);
        $this->assertSame('draft', $campaign->status);
        $this->assertSame('2026-11-01', $campaign->start_date->format('Y-m-d'));
        $this->assertSame('2026-11-30', $campaign->end_date->format('Y-m-d'));
        $this->assertSame('1250.50', $campaign->budget);
        $this->assertSame($data['objective'], $campaign->objective);
        $this->assertSame(['123456789', '987654321'], $campaign->meta_ad_ids);
        $this->assertDatabaseCount('campaigns', 1);
        $this->assertDatabaseHas('activities', ['type' => 'campaigns', 'company_id' => $company->id, 'campaign_id' => $campaign->id]);
    }

    public function test_existing_campaign_can_be_updated_via_json_without_changing_standard_form_redirects(): void
    {
        $company = $this->company();
        $this->actingAs($this->manager())->post('/marketing/campaigns', $this->campaignData($company))
            ->assertSessionHasNoErrors()->assertRedirect(route('marketing.campaigns.index', ['company_id' => $company->id, 'campaign_id' => 'all']));
        $campaign = Campaign::firstOrFail();
        $this->putJson('/marketing/campaigns/'.$campaign->id, $this->campaignData($company, ['name' => 'Actualizada', 'budget' => 500]))
            ->assertOk()->assertExactJson(['redirect' => route('marketing.campaigns.index', ['company_id' => $company->id, 'campaign_id' => 'all'])]);
        $this->assertSame('Actualizada', $campaign->fresh()->name);
        $this->assertSame('500.00', $campaign->fresh()->budget);
        $this->assertDatabaseCount('campaigns', 1);
    }

    public function test_required_campaign_fields_return_json_errors_without_saving(): void
    {
        $this->actingAs($this->manager())->postJson('/marketing/campaigns', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'name', 'channel', 'status', 'budget']);
        $this->assertDatabaseCount('campaigns', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public static function invalidCampaignData(): array
    {
        return [
            'unknown company' => [['company_id' => 999999], 'company_id'],
            'unknown channel' => [['channel' => 'invalid'], 'channel'],
            'end before start' => [['end_date' => '2026-10-31'], 'end_date'],
            'invalid date' => [['start_date' => 'not-a-date'], 'start_date'],
            'negative budget' => [['budget' => -1], 'budget'],
            'invalid ad ID' => [['meta_ad_ids' => '123456789,not-an-id'], 'meta_ad_ids.1'],
        ];
    }

    #[DataProvider('invalidCampaignData')]
    public function test_invalid_campaign_values_return_field_errors(array $overrides, string $field): void
    {
        $company = $this->company();
        $this->actingAs($this->manager())->postJson('/marketing/campaigns', $this->campaignData($company, $overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('campaigns', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_duplicate_meta_ad_ids_are_rejected_only_within_same_company(): void
    {
        $company = $this->company();
        Campaign::create(['company_id' => $company->id, 'name' => 'Existente', 'channel' => 'meta', 'status' => 'active', 'budget' => 0, 'meta_ad_ids' => ['123456789']]);
        $this->actingAs($this->manager())->postJson('/marketing/campaigns', $this->campaignData($company))
            ->assertUnprocessable()->assertJsonValidationErrors('meta_ad_ids');
        $this->assertDatabaseCount('campaigns', 1);
        $this->assertDatabaseCount('activities', 0);

        $other = $this->company('Otra empresa');
        $this->postJson('/marketing/campaigns', $this->campaignData($other))->assertCreated();
        $this->assertDatabaseCount('campaigns', 2);
    }

    public function test_campaign_with_linked_leads_cannot_be_moved_to_another_company(): void
    {
        $company = $this->company();
        $other = $this->company('Otra empresa');
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Existente', 'channel' => 'whatsapp', 'status' => 'active', 'budget' => 0]);
        Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Contacto', 'status' => 'nuevo']);
        $this->actingAs($this->manager())->putJson('/marketing/campaigns/'.$campaign->id, $this->campaignData($other))
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->assertSame($company->id, $campaign->fresh()->company_id);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_campaign_creation_requires_manager_access(): void
    {
        $company = $this->company();
        $this->postJson('/marketing/campaigns', $this->campaignData($company))->assertUnauthorized();
        foreach (['viewer', 'asesor'] as $role) {
            $user = User::factory()->create(['username' => 'campaign-'.$role, 'role' => $role, 'active' => true]);
            $this->actingAs($user)->get('/marketing/campaigns/create')->assertForbidden();
            $this->postJson('/marketing/campaigns', $this->campaignData($company))->assertForbidden();
        }
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_direct_create_route_renders_campaign_modal_with_current_company_selected(): void
    {
        $this->company();
        $company = $this->company('Klini');
        $response = $this->actingAs($this->manager())->get('/marketing/campaigns/create?company_id='.$company->id)
            ->assertOk()->assertViewIs('marketing.campaigns')->assertSee('id="campaign-create"', false)
            ->assertSee('data-dialog-auto-open', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame((string) $company->id, $xpath->query('//*[@id="new-campaign-company_id"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('', $document->getElementById('new-campaign-name')->getAttribute('value'));
        $this->assertSame('draft', $xpath->query('//*[@id="new-campaign-status"]/option[@selected]')->item(0)->getAttribute('value'));
    }

    public function test_campaign_modal_does_not_reuse_company_form_old_input(): void
    {
        $this->company();
        $response = $this->actingAs($this->manager())->withSession(['_old_input' => [
            'name' => 'Empresa pendiente', 'status' => 'inactive', 'objective' => 'Texto ajeno',
        ]])->get('/marketing?tab=general&create_company=1')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertSame('Empresa pendiente', $document->getElementById('new-company-name')->getAttribute('value'));
        $this->assertSame('', $document->getElementById('new-campaign-name')->getAttribute('value'));
        $this->assertSame('', $document->getElementById('new-campaign-objective')->textContent);
        $xpath = new \DOMXPath($document);
        $this->assertSame('draft', $xpath->query('//*[@id="new-campaign-status"]/option[@selected]')->item(0)->getAttribute('value'));
    }

    public function test_campaign_popup_entry_points_respect_permissions_and_conversations_preference(): void
    {
        $this->company();
        $this->actingAs($this->manager());
        foreach (['/marketing/campaigns', '/marketing'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-dialog-open="campaign-create"', false)
                ->assertSee('id="campaign-create"', false)->assertDontSee('data-dialog-auto-open', false);
        }
        $this->get('/marketing?tab=summary')->assertOk()->assertDontSee('data-dialog-open="campaign-create"', false);
        foreach (['/marketing/conversations', '/marketing/leads'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-dialog-open="campaign-create"', false)
                ->assertDontSee('id="campaign-create"', false);
        }
        $this->actingAs(User::factory()->create(['username' => 'campaign-reader', 'role' => 'viewer', 'active' => true]))
            ->get('/marketing/campaigns')->assertOk()->assertDontSee('data-dialog-open="campaign-create"', false)
            ->assertDontSee('id="campaign-create"', false);
    }
}
