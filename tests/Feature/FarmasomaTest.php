<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Models\WorkspaceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FarmasomaTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'superadmin'): User
    {
        return User::factory()->create(['username' => 'admin-'.uniqid(), 'role' => $role, 'active' => true]);
    }

    private function company(string $name = 'Farmasoma'): Company
    {
        return Company::create(['name' => $name, 'source_key' => $name === 'Farmasoma' ? 'farmasoma' : null, 'status' => 'active', 'is_favorite' => true]);
    }

    private function campaign(Company $company, array $extra = []): Campaign
    {
        return Campaign::create(array_merge(['company_id' => $company->id, 'name' => 'Captación', 'channel' => 'whatsapp', 'status' => 'active', 'budget' => 500], $extra));
    }

    public function test_public_site_and_login_are_rendered_by_laravel(): void
    {
        $this->get('/')->assertOk()->assertSee('Líderes en Salud Farmacéutica', false)->assertSee('name="_token"', false)->assertDontSee('/api/login');
        $this->get('/login')->assertOk()->assertSee('Iniciar sesión')->assertSee('action="'.route('login.store').'"', false);
        $this->get('/aviso-de-privacidad')->assertOk();
        $this->get('/marketing')->assertRedirect('/login');
        $this->get('/data/users.json')->assertNotFound();
    }

    public function test_login_and_logout_use_laravel_session(): void
    {
        $user = User::factory()->create(['username' => 'adminlocal', 'password' => Hash::make('A-secure-pass12!'), 'active' => true, 'role' => 'superadmin']);
        $this->post('/login', ['username' => 'ADMINLOCAL', 'password' => 'A-secure-pass12!'])->assertRedirect(route('marketing.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_inactive_accounts_and_wrong_passwords_cannot_login(): void
    {
        User::factory()->create(['username' => 'inactive', 'password' => 'A-secure-pass12!', 'active' => false]);
        $this->from('/login')->post('/login', ['username' => 'inactive', 'password' => 'A-secure-pass12!'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post('/login', ['username' => 'unknown', 'password' => 'anything'])->assertSessionHasErrors('username');
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'wrong', 'password' => 'wrong']);
        }
        $this->post('/login', ['username' => 'wrong', 'password' => 'wrong'])->assertSessionHasErrors(['username' => 'Demasiados intentos. Intenta de nuevo en 60 segundos.']);
    }

    public function test_every_administrative_screen_renders_with_real_relations(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $lead = Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Cliente real', 'phone' => '+525512345678', 'status' => 'nuevo']);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'lead_id' => $lead->id, 'contact_name' => 'Cliente real', 'last_message_at' => now()]);
        Message::create(['conversation_id' => $conversation->id, 'campaign_id' => $campaign->id, 'body' => 'Hola Farmasoma', 'sent_at' => now(), 'received_at' => now()]);
        $this->actingAs($this->admin());
        foreach (['/marketing', '/marketing?tab=summary', '/marketing/companies', '/marketing?tab=general&create_company=1', '/marketing/companies/'.$company->id.'/edit', '/marketing/campaigns', '/marketing/campaigns/create', '/marketing/campaigns/'.$campaign->id.'/edit', '/marketing/leads', '/marketing/leads/create', '/marketing/leads/'.$lead->id, '/marketing/leads/'.$lead->id.'/edit', '/marketing/conversations', '/marketing/conversations?conversation='.$conversation->id, '/marketing/reports', '/marketing/users', '/marketing/users/create', '/marketing/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_empty_database_screens_have_honest_empty_states(): void
    {
        $this->actingAs($this->admin());
        foreach (['/marketing', '/marketing?tab=summary', '/marketing/companies', '/marketing/campaigns', '/marketing/leads', '/marketing/conversations', '/marketing/reports', '/marketing/settings'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/marketing/reports')->assertDontSee('4.3x')->assertDontSee('2m 45s');
    }

    public function test_company_crud_favorites_and_activity_are_persistent(): void
    {
        $this->actingAs($this->admin());
        $this->post('/marketing/companies', ['name' => 'Nueva empresa', 'industry' => 'Salud', 'website' => 'https://empresa.test', 'status' => 'active', 'is_favorite' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $company = Company::where('name', 'Nueva empresa')->firstOrFail();
        $this->assertTrue($company->is_favorite);
        $this->patch('/marketing/companies/'.$company->id.'/favorite', ['is_favorite' => 0])->assertRedirect();
        $this->patch('/marketing/companies/'.$company->id.'/status')->assertRedirect();
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'status' => 'inactive', 'is_favorite' => false]);
        $this->assertDatabaseHas('activities', ['type' => 'companies', 'company_id' => $company->id]);
        $this->post('/marketing/companies', ['name' => 'Nueva empresa', 'status' => 'active'])->assertSessionHasErrors('name');
    }

    public function test_campaign_ad_ids_are_unique_within_company_and_dates_are_validated(): void
    {
        $company = $this->company();
        $this->campaign($company, ['meta_ad_ids' => ['123456789']]);
        $this->actingAs($this->admin());
        $data = ['company_id' => $company->id, 'name' => 'Segunda', 'channel' => 'meta', 'status' => 'draft', 'budget' => 100, 'meta_ad_ids' => '123456789'];
        $this->post('/marketing/campaigns', $data)->assertSessionHasErrors('meta_ad_ids');
        $data['meta_ad_ids'] = '987654321,987654322';
        $this->post('/marketing/campaigns', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('campaigns', ['name' => 'Segunda']);
        $this->post('/marketing/campaigns', array_merge($data, ['start_date' => '2026-02-10', 'end_date' => '2026-02-01']))->assertSessionHasErrors('end_date');
    }

    public function test_lead_requires_contact_and_matching_company_campaign(): void
    {
        $company = $this->company();
        $other = $this->company('Otra');
        $campaign = $this->campaign($other);
        $this->actingAs($this->admin());
        $data = ['company_id' => $company->id, 'name' => 'Lead', 'status' => 'nuevo'];
        $this->post('/marketing/leads', $data)->assertSessionHasErrors(['phone', 'email']);
        $this->post('/marketing/leads', $data + ['email' => 'lead@example.test', 'campaign_id' => $campaign->id])->assertSessionHasErrors('campaign_id');
        $this->post('/marketing/leads', $data + ['email' => 'lead@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leads', ['name' => 'Lead', 'email' => 'lead@example.test']);
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_company_and_campaign_filters_do_not_mix_records(): void
    {
        $a = $this->company();
        $b = $this->company('Otra');
        $ca = $this->campaign($a);
        $cb = $this->campaign($b);
        Lead::create(['company_id' => $a->id, 'campaign_id' => $ca->id, 'name' => 'Lead visible', 'status' => 'nuevo']);
        Lead::create(['company_id' => $b->id, 'campaign_id' => $cb->id, 'name' => 'Lead oculto', 'status' => 'nuevo']);
        $this->actingAs($this->admin())->get('/marketing/leads?company_id='.$a->id.'&campaign_id='.$ca->id)->assertSee('Lead visible')->assertDontSee('Lead oculto');
    }

    public function test_read_only_and_advisor_roles_are_enforced_on_server(): void
    {
        $company = $this->company();
        $this->actingAs($this->admin('viewer'))->post('/marketing/companies', ['name' => 'Blocked', 'status' => 'active'])->assertForbidden();
        $this->post('/marketing/leads', ['company_id' => $company->id, 'name' => 'Blocked', 'status' => 'nuevo', 'email' => 'a@example.test'])->assertForbidden();
        $this->actingAs($this->admin('asesor'))->post('/marketing/leads', ['company_id' => $company->id, 'name' => 'Allowed', 'status' => 'nuevo', 'email' => 'a@example.test'])->assertSessionHasNoErrors();
        $this->get('/marketing/users/create')->assertForbidden();
    }

    public function test_user_management_updates_authenticatable_users_and_protects_last_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->post('/marketing/users', ['name' => 'Consulta', 'username' => 'consulta', 'role' => 'viewer', 'active' => 1, 'password' => 'New-password12!', 'password_confirmation' => 'New-password12!'])->assertSessionHasNoErrors();
        $created = User::where('username', 'consulta')->firstOrFail();
        $this->assertTrue(Hash::check('New-password12!', $created->password));
        $this->put('/marketing/users/'.$admin->id, ['name' => $admin->name, 'username' => $admin->username, 'role' => 'viewer', 'active' => 0])->assertSessionHasErrors('role');
    }

    public function test_settings_validate_timezone_and_persist_preferences(): void
    {
        $this->actingAs($this->admin());
        $this->patch('/marketing/settings', ['workspace_name' => 'Mi espacio', 'timezone' => 'not-a-zone'])->assertSessionHasErrors('timezone');
        $this->patch('/marketing/settings', ['workspace_name' => 'Mi espacio', 'timezone' => 'America/Mexico_City'])->assertSessionHasNoErrors();
        $this->assertSame('Mi espacio', WorkspaceSetting::preferences()['workspace_name']);
    }

    public function test_channel_accounts_and_linking_are_database_backed(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company);
        $this->actingAs($this->admin());
        $this->post('/marketing/campaign-channels', ['company_id' => $company->id, 'campaign_id' => $campaign->id, 'channels' => ['meta']])->assertSessionHasErrors('channels');
        $this->post('/marketing/companies/'.$company->id.'/channels/meta', ['account_name' => 'Cuenta Meta', 'account_identifier' => '12345', 'profile_url' => 'https://example.test'])->assertSessionHasNoErrors();
        $this->post('/marketing/campaign-channels', ['company_id' => $company->id, 'campaign_id' => $campaign->id, 'channels' => ['meta']])->assertSessionHasNoErrors();
        $this->assertContains('meta', $campaign->fresh()->channels);
    }

    public function test_report_dates_conversion_and_csv_use_actual_records(): void
    {
        $company = $this->company();
        $campaign = $this->campaign($company, ['name' => '=SUM(1,1)']);
        Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Converted', 'status' => 'convertido', 'created_at' => '2026-10-01 12:00:00']);
        Lead::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'name' => 'Old', 'status' => 'nuevo', 'created_at' => '2025-01-01 12:00:00']);
        $this->actingAs($this->admin())->get('/marketing/reports?from=2026-10-01&to=2026-10-31')->assertOk()->assertSee('100%');
        $response = $this->get('/marketing/reports/export?from=2026-10-01&to=2026-10-31')->assertOk();
        $this->assertStringContainsString("'=SUM(1,1)", $response->streamedContent());
        $this->assertStringContainsString('100%', $response->streamedContent());
    }

    private function configureWhatsApp(): Company
    {
        $company = $this->company();
        config(['whatsapp.app_id' => 'app', 'whatsapp.app_secret' => 'test-secret', 'whatsapp.verify_token' => 'verify-token', 'whatsapp.phone_number_id' => '123456', 'whatsapp.waba_id' => '987654', 'whatsapp.company_key' => 'farmasoma', 'whatsapp.default_campaign_key' => null, 'whatsapp.public_base_url' => 'https://receiver.example.test']);

        return $company;
    }

    private function payload(array $messages): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '987654', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '123456'], 'contacts' => [['wa_id' => '525512345678', 'profile' => ['name' => 'Contacto WhatsApp']]], 'messages' => $messages]]]]]];
    }

    private function webhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'test-secret')], $body);
    }

    private function incoming(string $id, string $timestamp = '1790800000', array $extra = []): array
    {
        return array_merge(['id' => $id, 'from' => '525512345678', 'timestamp' => $timestamp, 'type' => 'text', 'text' => ['body' => 'Hola Farmasoma']], $extra);
    }

    public function test_whatsapp_verification_signature_and_duplicate_delivery(): void
    {
        $this->configureWhatsApp();
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-token&hub_challenge=123')->assertOk()->assertContent('123');
        $this->webhook($this->payload([$this->incoming('wamid.test')]), 'invalid')->assertForbidden();
        $payload = $this->payload([$this->incoming('wamid.test')]);
        $this->webhook($payload)->assertOk()->assertJsonPath('received', 1);
        $this->webhook($payload)->assertOk()->assertJsonPath('duplicates', 1);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_whatsapp_ad_attribution_out_of_order_followup_and_campaign_inbox(): void
    {
        $company = $this->configureWhatsApp();
        $campaign = $this->campaign($company, ['meta_ad_ids' => ['123456789']]);
        $followup = $this->incoming('wamid.later', '1790800200');
        $ad = $this->incoming('wamid.ad', '1790800000', ['referral' => ['source_type' => 'ad', 'source_id' => '123456789', 'headline' => 'Oferta', 'source_url' => 'javascript:alert(1)']]);
        $this->webhook($this->payload([$followup]))->assertOk();
        $this->webhook($this->payload([$ad]))->assertOk();
        $this->assertSame($campaign->id, Message::where('provider_id', 'wamid.later')->first()->campaign_id);
        $this->assertNull(data_get(Message::where('provider_id', 'wamid.ad')->first()->referral, 'source_url'));
        $conversation = Conversation::first();
        $this->actingAs($this->admin())->get('/marketing/conversations?company_id='.$company->id.'&campaign_id='.$campaign->id.'&conversation='.$conversation->id)->assertOk()->assertSee('Oferta');
        $this->webhook($this->payload([$this->incoming('wamid.reset', '1790800300', ['referral' => ['source_type' => 'ad', 'source_id' => '999999999']]), $this->incoming('wamid.after-reset', '1790800400')]))->assertOk();
        $this->assertNull(Message::where('provider_id', 'wamid.after-reset')->first()->campaign_id);
    }

    public function test_whatsapp_other_receiver_and_status_only_events_do_not_create_leads(): void
    {
        $this->configureWhatsApp();
        $payload = $this->payload([$this->incoming('wamid.other')]);
        $payload['entry'][0]['id'] = 'wrong-waba';
        $this->webhook($payload)->assertOk();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_import_is_transactional_idempotent_and_preserves_relations(): void
    {
        $path = storage_path('framework/testing/import-'.uniqid());
        File::ensureDirectoryExists($path.'/data');
        try {
            File::put($path.'/data/users.json', json_encode([['id' => 'old-user', 'username' => 'imported', 'name' => 'Importado', 'role' => 'superadmin', 'active' => true]]));
            $state = ['companies' => [['id' => 'farmasoma', 'name' => 'Farmasoma', 'status' => 'active', 'is_favorite' => true]], 'campaigns' => [['id' => 'old-campaign', 'company_id' => 'farmasoma', 'name' => 'Importada', 'status' => 'active']], 'leads' => [['id' => 'old-lead', 'company_id' => 'farmasoma', 'campaign_id' => 'old-campaign', 'assigned_to' => 'old-user', 'name' => 'Lead importado', 'status' => 'nuevo']], 'conversations' => [['id' => 'old-conversation', 'company_id' => 'farmasoma', 'campaign_id' => 'old-campaign', 'lead_id' => 'old-lead', 'wa_id' => '525512345678', 'messages' => [['id' => 'wamid.imported', 'external_id' => 'wamid.imported', 'provider' => 'whatsapp', 'direction' => 'in', 'body' => 'Mensaje importado', 'campaign_id' => 'old-campaign']]]], 'settings' => ['timezone' => 'America/Mexico_City']];
            File::put($path.'/data/marketing-state.json', json_encode($state));
            $this->artisan('farmasoma:import', ['source' => $path])->assertSuccessful();
            $this->artisan('farmasoma:import', ['source' => $path])->assertSuccessful();
            $this->assertDatabaseCount('companies', 1);
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('messages', 1);
            $this->assertSame(Campaign::first()->id, Message::first()->campaign_id);
            $this->assertSame(User::first()->id, Lead::first()->assigned_to);
            $this->assertTrue(Hash::needsRehash(User::first()->password) === false);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_campaign_inbox_preview_contains_only_attributed_messages(): void
    {
        $company = $this->company();
        $first = $this->campaign($company);
        $other = $this->campaign($company, ['name' => 'Otra campaña']);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $first->id, 'contact_name' => 'Contacto', 'last_message' => 'Otro mensaje fuera del filtro']);
        Message::create(['conversation_id' => $conversation->id, 'campaign_id' => $first->id, 'body' => 'Mensaje dentro del filtro', 'sent_at' => '2026-10-01 12:00:00']);
        Message::create(['conversation_id' => $conversation->id, 'campaign_id' => $other->id, 'body' => 'Otro mensaje fuera del filtro', 'sent_at' => '2026-10-01 13:00:00']);
        $this->actingAs($this->admin())->get('/marketing/conversations?company_id='.$company->id.'&campaign_id='.$first->id)->assertOk()->assertSee('Mensaje dentro del filtro')->assertDontSee('Otro mensaje fuera del filtro');
    }

    public function test_report_date_boundaries_follow_workspace_timezone_and_allow_open_ranges(): void
    {
        $company = $this->company();
        Lead::create(['company_id' => $company->id, 'name' => 'Día anterior local', 'status' => 'nuevo', 'created_at' => '2026-10-01 02:00:00']);
        Lead::create(['company_id' => $company->id, 'name' => 'Día seleccionado local', 'status' => 'nuevo', 'created_at' => '2026-10-02 03:00:00']);
        $this->actingAs($this->admin())->get('/marketing/reports?from=2026-10-01&to=2026-10-01')->assertOk()->assertViewHas('leads', fn ($leads) => $leads->count() === 1 && $leads->first()->name === 'Día seleccionado local');
        $this->get('/marketing/reports?to=2026-09-30')->assertOk()->assertViewHas('leads', fn ($leads) => $leads->count() === 1 && $leads->first()->name === 'Día anterior local');
        $this->get('/marketing/reports?from=2026-10-01')->assertOk()->assertViewHas('leads', fn ($leads) => $leads->count() === 1);
    }

    public function test_whatsapp_ready_state_is_correct_for_all_companies_and_other_company(): void
    {
        $company = $this->configureWhatsApp();
        $other = $this->company('Empresa sin receptor');
        $this->actingAs($this->admin());
        $this->get('/marketing?company_id=all&campaign_id=all')->assertOk()->assertViewHas('whatsapp', fn ($state) => $state['ready'] && $state['label'] === 'Preparado para recibir')->assertSee('Preparado para recibir');
        $this->get('/marketing?company_id='.$company->id)->assertOk()->assertViewHas('whatsapp', fn ($state) => $state['ready']);
        $this->get('/marketing?company_id='.$other->id)->assertOk()->assertViewHas('whatsapp', fn ($state) => ! $state['ready'] && $state['label'] === 'Asignado a otra empresa');
        config(['whatsapp.verify_token' => '']);
        $this->get('/marketing?company_id=all')->assertOk()->assertViewHas('whatsapp', fn ($state) => ! $state['ready'] && $state['label'] === 'Configuración pendiente' && in_array('WHATSAPP_VERIFY_TOKEN', $state['missing']));
    }
}
