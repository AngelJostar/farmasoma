<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardCompanyInfoTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => 'dashboard-'.$role, 'role' => $role, 'active' => true]);
    }

    private function company(array $attributes = []): Company
    {
        return Company::create(array_replace([
            'name' => 'Farmasoma', 'industry' => 'Salud farmacéutica', 'website' => 'https://farmasoma.example.test',
            'status' => 'active', 'is_favorite' => true, 'contact_name' => 'Contacto Farmasoma',
            'email' => 'contacto@farmasoma.example.test', 'phone' => '+525500001234',
        ], $attributes));
    }

    public function test_general_information_shows_the_selected_company_and_retains_selection_in_tabs(): void
    {
        $this->company(['name' => 'Otra empresa', 'industry' => 'Industria ajena', 'contact_name' => 'Contacto ajeno']);
        $company = $this->company();
        $response = $this->actingAs($this->user())->get('/marketing?tab=general&company_id='.$company->id.'&campaign_id=all')
            ->assertOk()->assertViewHas('tab', 'general')
            ->assertViewHas('company', fn ($selected) => $selected->id === $company->id)
            ->assertSee('Información general')->assertSee('Salud farmacéutica')->assertSee('Contacto Farmasoma')
            ->assertSee('contacto@farmasoma.example.test')->assertSee('+525500001234')
            ->assertSee('href="https://farmasoma.example.test"', false)->assertDontSee('Industria ajena')->assertDontSee('Contacto ajeno')
            ->assertDontSee('Canales e integraciones')->assertDontSee('aria-label="Resumen de marketing"', false);

        foreach (['general', 'summary', 'channels', 'reports'] as $tab) {
            $response->assertSee(route('marketing.dashboard', ['company_id' => $company->id, 'campaign_id' => 'all', 'tab' => $tab]));
        }
    }

    public function test_all_companies_selection_shows_prompt_instead_of_individual_contact_data(): void
    {
        $company = $this->company();
        $this->actingAs($this->user())->get('/marketing?tab=general&company_id=all')
            ->assertOk()->assertViewHas('tab', 'general')->assertViewHas('company', null)
            ->assertSee('Selecciona una empresa')->assertDontSee('Contacto Farmasoma')
            ->assertDontSee('contacto@farmasoma.example.test')->assertDontSee('+525500001234')
            ->assertDontSee(route('marketing.companies.edit', $company));
    }

    public function test_empty_workspace_general_tab_does_not_require_a_company(): void
    {
        $this->actingAs($this->user())->get('/marketing?tab=general')
            ->assertOk()->assertViewHas('company', null)->assertSee('Selecciona una empresa');
    }

    public function test_edit_company_link_is_only_available_to_managers(): void
    {
        $company = $this->company();
        $url = '/marketing?tab=general&company_id='.$company->id;
        $this->actingAs($this->user())->get($url)->assertOk()->assertSee(route('marketing.companies.edit', $company));
        $this->actingAs($this->user('viewer'))->get($url)->assertOk()->assertSee('Contacto Farmasoma')
            ->assertDontSee(route('marketing.companies.edit', $company));
    }

    public function test_unsafe_legacy_website_is_not_rendered_as_a_link(): void
    {
        $company = $this->company(['website' => 'javascript:alert(1)']);
        $this->actingAs($this->user())->get('/marketing?tab=general&company_id='.$company->id)
            ->assertOk()->assertDontSee('href="javascript:', false);
    }

    public function test_existing_legal_details_and_legacy_contacts_are_shown_when_available(): void
    {
        $company = $this->company([
            'legal_name' => 'Farmasoma S.A. de C.V.', 'address' => 'Domicilio comercial registrado',
            'notes' => 'Notas de atención comercial', 'email' => null, 'phone' => null,
            'contact_email' => 'legado@example.test', 'contact_phone' => '+525599998765',
        ]);
        $this->actingAs($this->user())->get('/marketing?tab=general&company_id='.$company->id)
            ->assertOk()->assertSee('Farmasoma S.A. de C.V.')->assertSee('Domicilio comercial registrado')
            ->assertSee('Notas de atención comercial')->assertSee('legado@example.test')->assertSee('+525599998765');
    }

    public static function existingTabs(): array
    {
        return [
            'summary remains available' => ['summary', 'summary'],
            'channels remains available' => ['channels', 'channels'],
            'default remains channels' => [null, 'channels'],
            'unknown tab falls back to channels' => ['unknown', 'channels'],
        ];
    }

    #[DataProvider('existingTabs')]
    public function test_existing_dashboard_tabs_keep_their_behavior(?string $requested, string $expected): void
    {
        $this->company();
        $this->actingAs($this->user())->get('/marketing'.($requested === null ? '' : '?tab='.$requested))
            ->assertOk()->assertViewHas('tab', $expected);
    }
}
