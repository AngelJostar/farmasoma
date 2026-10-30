<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyFormTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create(['username' => 'company-manager', 'role' => 'admin', 'active' => true]);
    }

    public static function websites(): array
    {
        return [
            'www without scheme' => ['www.klini.us', 'https://www.klini.us'],
            'domain without scheme' => ['klini.us', 'https://klini.us'],
            'domain with path and whitespace' => ['  www.klini.us/contacto?from=marketing#contacto  ', 'https://www.klini.us/contacto?from=marketing#contacto'],
            'explicit HTTPS' => ['https://www.klini.us', 'https://www.klini.us'],
            'explicit HTTP' => ['http://www.klini.us', 'http://www.klini.us'],
            'optional empty' => ['', null],
            'optional whitespace' => ['   ', null],
            'optional null' => [null, null],
        ];
    }

    #[DataProvider('websites')]
    public function test_company_creation_accepts_websites_and_returns_modal_redirect(?string $website, ?string $stored): void
    {
        $response = $this->actingAs($this->manager())->postJson('/marketing/companies', [
            'name' => 'Klini', 'industry' => 'Tecnologia', 'website' => $website,
            'status' => 'active', 'is_favorite' => false,
        ]);

        $response->assertCreated();
        $company = Company::where('name', 'Klini')->firstOrFail();
        $this->assertSame($stored, $company->website);
        $response->assertExactJson(['redirect' => route('marketing.dashboard', ['company_id' => $company->id, 'campaign_id' => 'all', 'tab' => 'general'])]);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseHas('activities', ['type' => 'companies', 'company_id' => $company->id]);
    }

    public static function invalidWebsites(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,hello'],
            'FTP' => ['ftp://www.klini.us'],
            'malformed HTTPS' => ['https:/www.klini.us'],
            'plain phrase' => ['not a website'],
            'missing host' => ['https://'],
            'array input' => [['www.klini.us']],
            'numeric input' => [12345],
        ];
    }

    #[DataProvider('invalidWebsites')]
    public function test_invalid_websites_return_field_errors_without_creating_company(mixed $website): void
    {
        $this->actingAs($this->manager())->postJson('/marketing/companies', [
            'name' => 'Invalid company', 'website' => $website, 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('website');

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_website_can_be_updated_without_scheme_through_standard_form(): void
    {
        $company = Company::create(['name' => 'Klini', 'website' => 'https://old.example.test', 'status' => 'active']);
        $this->actingAs($this->manager())->put('/marketing/companies/'.$company->id, [
            'name' => 'Klini', 'website' => 'www.klini.us', 'status' => 'active',
        ])->assertSessionHasNoErrors()->assertRedirect(route('marketing.dashboard', ['company_id' => $company->id, 'campaign_id' => 'all', 'tab' => 'general']));

        $this->assertSame('https://www.klini.us', $company->fresh()->website);
        $this->assertDatabaseCount('companies', 1);
    }

    public function test_normal_form_validation_keeps_input_and_errors_through_legacy_create_redirect(): void
    {
        $this->actingAs($this->manager())->from('/marketing/companies/create')->post('/marketing/companies', [
            'name' => 'Klini', 'website' => 'not a website', 'status' => 'active',
        ])->assertRedirect('/marketing/companies/create')->assertSessionHasErrors('website')->assertSessionHasInput('name', 'Klini');
        $redirect = $this->get('/marketing/companies/create')->assertRedirect()
            ->assertSessionHasErrors('website')->assertSessionHasInput('name', 'Klini');
        $response = $this->get($redirect->headers->get('Location'))->assertOk()
            ->assertViewIs('marketing.dashboard')
            ->assertSee('data-dialog-auto-open', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertSame('Klini', $document->getElementById('new-company-name')->getAttribute('value'));
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@id="new-company-website"]/../small[@class="field-error"]')->length);
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_modal_validates_required_and_duplicate_names_without_saving(): void
    {
        Company::create(['name' => 'Farmasoma', 'status' => 'active']);
        $this->actingAs($this->manager())->postJson('/marketing/companies', [
            'name' => '', 'website' => 'www.klini.us', 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/marketing/companies', [
            'name' => 'Farmasoma', 'website' => 'www.klini.us', 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('companies', 1);
    }

    public function test_legacy_create_route_opens_dashboard_modal_and_preserves_company_campaign_scope(): void
    {
        Company::create(['name' => 'Farmasoma', 'status' => 'active']);
        $company = Company::create(['name' => 'Klini', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Captación', 'channel' => 'whatsapp', 'status' => 'draft', 'budget' => 0]);
        $scope = ['company_id' => $company->id, 'campaign_id' => $campaign->id];
        $target = route('marketing.dashboard', $scope + ['tab' => 'general', 'create_company' => 1]);
        $this->actingAs($this->manager())->get('/marketing/companies/create?'.http_build_query($scope))->assertRedirect($target);
        $this->get($target)->assertOk()->assertViewIs('marketing.dashboard')->assertViewHas('tab', 'general')
            ->assertViewHas('company', fn ($selected) => $selected->id === $company->id)
            ->assertViewHas('campaign', fn ($selected) => $selected->id === $campaign->id)
            ->assertSee('id="company-create"', false)->assertSee('data-dialog-auto-open', false);
    }

    public function test_company_creation_is_available_only_in_dashboard_and_sidebar_has_no_companies_menu(): void
    {
        $this->actingAs($this->manager());
        $this->get('/marketing?tab=general')->assertOk()->assertSee('data-dialog-open="company-create"', false)
            ->assertSee('id="company-create"', false)->assertDontSee('data-dialog-auto-open', false);
        foreach (['/marketing/companies', '/marketing/campaigns', '/marketing/conversations', '/marketing/leads', '/marketing/settings'] as $url) {
            $response = $this->get($url)->assertOk()->assertDontSee('data-dialog-open="company-create"', false)
                ->assertDontSee('id="company-create"', false);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $this->assertSame(0, $xpath->query('//nav[@class="sas-navigation"]//a[normalize-space(.)="Empresas"]')->length);
        }
        $this->get('/marketing/companies')->assertOk()->assertSee('href="'.route('marketing.companies.create'), false);
        foreach (['viewer', 'asesor'] as $role) {
            $this->actingAs(User::factory()->create(['username' => 'company-'.$role, 'role' => $role, 'active' => true]));
            $this->get('/marketing?tab=general')->assertOk()->assertDontSee('data-dialog-open="company-create"', false)
                ->assertDontSee('id="company-create"', false);
        }
    }

    public function test_old_input_from_another_form_does_not_populate_new_company_modal(): void
    {
        $response = $this->actingAs($this->manager())->withSession(['_old_input' => [
            'name' => 'Campaign draft', 'website' => 'unrelated.example.test', 'status' => 'draft', 'is_favorite' => 1,
        ]])->get('/marketing?tab=general')->assertOk();

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertSame('', $document->getElementById('new-company-name')->getAttribute('value'));
        $this->assertSame('', $document->getElementById('new-company-website')->getAttribute('value'));
        $xpath = new \DOMXPath($document);
        $this->assertSame('active', $xpath->query('//*[@id="new-company-status"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame(0, $xpath->query('//*[@id="company-create"]//input[@name="is_favorite" and @checked]')->length);
    }

    public function test_company_modal_restores_own_input_when_opened_from_dashboard(): void
    {
        $response = $this->actingAs($this->manager())->withSession(['_old_input' => [
            'name' => 'Klini', 'website' => 'www.klini.us', 'status' => 'inactive',
        ]])->get('/marketing?tab=general&create_company=1')->assertOk();

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertSame('Klini', $document->getElementById('new-company-name')->getAttribute('value'));
        $this->assertSame('www.klini.us', $document->getElementById('new-company-website')->getAttribute('value'));
    }

    public function test_standard_creation_and_json_update_return_to_saved_company_general_information(): void
    {
        $response = $this->actingAs($this->manager())->post('/marketing/companies', [
            'name' => 'Klini', 'website' => 'www.klini.us', 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $company = Company::firstOrFail();
        $target = route('marketing.dashboard', ['company_id' => $company->id, 'campaign_id' => 'all', 'tab' => 'general']);
        $response->assertRedirect($target);
        $this->putJson('/marketing/companies/'.$company->id, [
            'name' => 'Klini actualizada', 'website' => 'www.klini.us', 'status' => 'active',
        ])->assertOk()->assertExactJson(['redirect' => $target]);
        $this->get($target)->assertOk()->assertViewHas('company', fn ($selected) => $selected->id === $company->id)
            ->assertSee('Klini actualizada');
    }

    public function test_company_creation_requires_manager_access(): void
    {
        $this->postJson('/marketing/companies', ['name' => 'Klini', 'status' => 'active'])->assertUnauthorized();
        $viewer = User::factory()->create(['username' => 'company-viewer', 'role' => 'viewer', 'active' => true]);
        $this->actingAs($viewer)->get('/marketing/companies/create')->assertForbidden();
        $this->postJson('/marketing/companies', ['name' => 'Klini', 'status' => 'active'])->assertForbidden();
        $this->assertDatabaseCount('companies', 0);
    }
}
