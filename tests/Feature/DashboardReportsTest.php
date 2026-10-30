<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardReportsTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->create(['username' => 'report-manager', 'role' => 'admin', 'active' => true]);
    }

    private function company(string $name): Company
    {
        return Company::create(['name' => $name, 'status' => 'active']);
    }

    private function campaign(Company $company, string $name): Campaign
    {
        return Campaign::create(['company_id' => $company->id, 'name' => $name, 'channel' => 'whatsapp', 'status' => 'active', 'budget' => 500]);
    }

    public function test_reports_tab_shows_same_filtered_real_data_as_existing_reports_route(): void
    {
        $company = $this->company('Farmasoma');
        $campaign = $this->campaign($company, 'Captación visible');
        $other = $this->company('Klini');
        $otherCampaign = $this->campaign($other, 'Campaña ajena');
        Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Conversión del mes', 'status' => 'convertido', 'created_at' => '2026-10-15 12:00:00']);
        Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Registro anterior', 'status' => 'nuevo', 'created_at' => '2026-09-01 12:00:00']);
        Lead::create(['company_id' => $other->id, 'campaign_id' => $otherCampaign->id, 'name' => 'Registro ajeno', 'status' => 'nuevo', 'created_at' => '2026-10-15 12:00:00']);
        Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'contact_name' => 'Cliente', 'created_at' => '2026-10-15 12:00:00']);
        $scope = ['company_id' => $company->id, 'campaign_id' => 'all'];
        $filters = $scope + ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $this->actingAs($this->manager());
        $tab = $this->get('/marketing?'.http_build_query($filters + ['tab' => 'reports']))
            ->assertOk()->assertViewIs('marketing.dashboard')->assertViewHas('tab', 'reports')
            ->assertViewHas('stats', ['Leads registrados' => 1, 'Conversaciones' => 1, 'Leads convertidos' => 1, 'Tasa de conversión' => '100%'])
            ->assertSee('Resumen de reportes')->assertSee('Captación visible')->assertDontSee('Campaña ajena');
        $standalone = $this->get('/marketing/reports?'.http_build_query($filters))->assertOk();
        $this->assertSame($standalone->viewData('stats'), $tab->viewData('stats'));
        $this->assertSame($standalone->viewData('rows')->toArray(), $tab->viewData('rows')->toArray());
        $this->assertSame($standalone->viewData('leads')->modelKeys(), $tab->viewData('leads')->modelKeys());

        $document = new \DOMDocument;
        @$document->loadHTML($tab->getContent());
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//form[.//input[@name="from"] and .//input[@name="to"]]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame(route('marketing.dashboard'), $form->getAttribute('action'));
        $this->assertSame('reports', $xpath->query('.//input[@name="tab"]', $form)->item(0)->getAttribute('value'));
        $this->assertSame((string) $company->id, $xpath->query('.//input[@name="company_id"]', $form)->item(0)->getAttribute('value'));
        $tab->assertSee(route('marketing.reports.export', $filters));
    }

    public function test_reports_tab_supports_all_companies_and_campaign_scope(): void
    {
        $a = $this->company('Farmasoma');
        $b = $this->company('Klini');
        $ca = $this->campaign($a, 'Campaña A');
        $cb = $this->campaign($b, 'Campaña B');
        Lead::create(['company_id' => $a->id, 'campaign_id' => $ca->id, 'name' => 'Lead A', 'status' => 'nuevo']);
        Lead::create(['company_id' => $b->id, 'campaign_id' => $cb->id, 'name' => 'Lead B', 'status' => 'convertido']);
        $this->actingAs($this->manager())->get('/marketing?tab=reports&company_id=all&campaign_id=all')
            ->assertOk()->assertViewHas('leads', fn ($leads) => $leads->count() === 2)->assertSee('Campaña A')->assertSee('Campaña B');
        $this->get('/marketing?tab=reports&company_id='.$b->id.'&campaign_id='.$cb->id)
            ->assertOk()->assertViewHas('leads', fn ($leads) => $leads->count() === 1 && $leads->first()->name === 'Lead B')
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['campaign'] === 'Campaña B');
    }

    public function test_report_date_validation_is_preserved_in_dashboard_route_and_export(): void
    {
        $this->actingAs($this->manager());
        foreach (['/marketing?tab=reports&', '/marketing/reports?', '/marketing/reports/export?'] as $url) {
            $this->from('/marketing?tab=reports')->get($url.'from=2026-10-31&to=2026-10-01')
                ->assertRedirect('/marketing?tab=reports')->assertSessionHasErrors('to');
            $this->get($url.'from=not-a-date')->assertSessionHasErrors('from');
        }
    }

    public function test_empty_reports_tab_has_zero_totals(): void
    {
        $this->actingAs($this->manager())->get('/marketing?tab=reports&company_id=all&campaign_id=all')
            ->assertOk()->assertViewHas('stats', ['Leads registrados' => 0, 'Conversaciones' => 0, 'Leads convertidos' => 0, 'Tasa de conversión' => '0%'])
            ->assertViewHas('rows', fn ($rows) => $rows->isEmpty())->assertViewHas('leads', fn ($leads) => $leads->isEmpty());
    }

    public function test_all_dashboard_tabs_keep_navigation_inside_dashboard_without_campaign_selector(): void
    {
        $company = $this->company('Farmasoma');
        $this->campaign($company, 'Captación');
        $this->actingAs($this->manager());
        $scope = ['company_id' => $company->id, 'campaign_id' => 'all'];
        foreach (['summary', 'reports', 'channels', 'general'] as $tab) {
            $response = $this->get('/marketing?'.http_build_query($scope + ['tab' => $tab]))
                ->assertOk()->assertViewHas('tab', $tab)->assertDontSee('aria-label="Selección de campaña"', false);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $links = $xpath->query('//nav[@aria-label="Secciones del panel de marketing"]/a');
            $this->assertSame(4, $links->length);
            foreach (['summary', 'reports', 'channels', 'general'] as $index => $target) {
                $link = $links->item($index);
                $this->assertSame(route('marketing.dashboard', $scope + ['tab' => $target]), $link->getAttribute('href'));
                $this->assertSame($target === $tab ? 'page' : '', $link->getAttribute('aria-current'));
            }
        }
    }
}
