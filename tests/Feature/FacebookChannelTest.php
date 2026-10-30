<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FacebookConnection;
use App\Models\FacebookPublication;
use App\Models\User;
use App\Services\FacebookPageClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacebookChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['facebook.api_version' => 'v26.0', 'whatsapp.app_secret' => 'test-app-secret']);
    }

    private function manager(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function company(string $name = 'Facebook company'): Company
    {
        return Company::create(['name' => $name, 'status' => 'active']);
    }

    private function connection(Company $company, string $pageId = '123456'): FacebookConnection
    {
        return FacebookConnection::create([
            'company_id' => $company->id, 'page_id' => $pageId, 'page_name' => 'Página de prueba',
            'page_access_token' => 'private-page-token', 'status' => 'connected', 'verified_at' => now(),
        ]);
    }

    private function publication(FacebookConnection $connection, ?User $user = null): FacebookPublication
    {
        return FacebookPublication::create([
            'company_id' => $connection->company_id, 'facebook_connection_id' => $connection->id,
            'page_id' => $connection->page_id, 'created_by' => $user?->id,
            'message' => 'Texto revisado por la empresa', 'link' => 'https://example.com/producto', 'status' => 'draft',
        ]);
    }

    private function endpoint(Company $company, string $suffix = ''): string
    {
        return '/marketing/companies/'.$company->id.'/facebook'.$suffix;
    }

    private function publishEndpoint(Company $company, FacebookPublication $publication): string
    {
        return $this->endpoint($company, '/publications/'.$publication->id.'/publish');
    }

    public function test_connect_verifies_the_token_identity_and_encrypts_it_without_exposing_it(): void
    {
        $company = $this->company();
        $company->update(['channels' => ['whatsapp' => ['account_name' => 'Existing WhatsApp']]]);
        Http::fake(['https://graph.facebook.com/v26.0/me*' => Http::response(['id' => '123456', 'name' => 'Mi página', 'category' => 'Health'])]);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'page_id' => '123456', 'meta_access_token' => 'very-private-page-token',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $connection = FacebookConnection::sole();
        $this->assertSame('very-private-page-token', $connection->page_access_token);
        $this->assertNotSame('very-private-page-token', DB::table('facebook_connections')->value('page_access_token'));
        $this->assertArrayNotHasKey('page_access_token', $connection->toArray());
        $this->assertSame('connected', $connection->status);
        $this->assertNotNull($connection->verified_at);
        $this->assertSame('Mi página', $company->fresh()->channels['facebook']['account_name']);
        $this->assertSame('Existing WhatsApp', $company->fresh()->channels['whatsapp']['account_name']);
        $this->assertStringNotContainsString('very-private', json_encode($company->fresh()->channels));
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/me?')
            && ! str_contains($request->url(), 'very-private')
            && $request->hasHeader('Authorization', 'Bearer very-private-page-token')
            && $request['fields'] === 'id,name,category'
            && $request['appsecret_proof'] === hash_hmac('sha256', 'very-private-page-token', 'test-app-secret'));
        Http::assertSentCount(1);

        $response = $this->get($this->endpoint($company))->assertOk()->assertDontSee('very-private-page-token');
        $this->assertArrayNotHasKey('page_access_token', $response->viewData('connection')->getAttributes());
        $this->assertSame(['company_id' => $company->id, 'campaign_id' => 'all'], $response->viewData('scope'));
    }

    public function test_page_mismatch_or_user_token_does_not_replace_an_existing_connection(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $before = $connection->getRawOriginal('page_access_token');
        Http::fakeSequence()->push(['id' => '999', 'name' => 'Other page', 'category' => 'Business'])
            ->push(['id' => '123456', 'name' => 'User profile']);
        $this->actingAs($this->manager());
        foreach (range(1, 2) as $attempt) {
            $this->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'rejected-sensitive-token',
            ])->assertRedirect()->assertSessionHasErrors('meta_access_token');
            $this->assertSame($before, $connection->fresh()->getRawOriginal('page_access_token'));
            $this->assertSame('connected', $connection->fresh()->status);
            $this->assertArrayNotHasKey('meta_access_token', session('_old_input', []));
        }
    }

    public function test_rejected_connection_and_validation_never_flash_tokens_or_provider_messages(): void
    {
        $company = $this->company();
        Http::fake(['*' => Http::response(['error' => ['code' => 190, 'message' => 'SENSITIVE PROVIDER BODY']], 400)]);
        $this->actingAs($this->manager())->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
            'page_id' => '123456', 'meta_access_token' => 'SENSITIVE-TOKEN',
        ])->assertRedirect()->assertSessionHasErrors('meta_access_token');
        $this->assertDatabaseCount('facebook_connections', 0);
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
        $this->post($this->endpoint($company, '/connection'), [
            'page_id' => 'not-numeric', 'meta_access_token' => 'SENSITIVE-TOKEN',
        ])->assertSessionHasErrors('page_id');
        $this->assertArrayNotHasKey('meta_access_token', session('_old_input', []));
        Http::assertSentCount(1);
    }

    public function test_viewers_cannot_view_connect_verify_save_or_publish(): void
    {
        $company = $this->company();
        $publication = $this->publication($this->connection($company));
        Http::fake();
        $this->actingAs($this->manager('viewer'))->get($this->endpoint($company))->assertForbidden();
        foreach (['/connection', '/verify', '/drafts', '/publications/'.$publication->id.'/publish'] as $suffix) {
            $this->postJson($this->endpoint($company, $suffix), ['confirmed' => true])->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_company_scope_filters_history_and_blocks_cross_company_publication(): void
    {
        $first = $this->company('First');
        $second = $this->company('Second');
        $firstDraft = $this->publication($this->connection($first));
        $secondDraft = $this->publication($this->connection($second, '987654'));
        Http::fake();
        $this->actingAs($this->manager())->get($this->endpoint($first).'?company_id='.$second->id)
            ->assertOk()->assertViewHas('company', fn ($company) => $company->id === $first->id)
            ->assertViewHas('publications', fn ($items) => $items->modelKeys() === [$firstDraft->id]);
        $this->postJson($this->publishEndpoint($first, $secondDraft), ['confirmed' => true])->assertNotFound();
        $this->assertSame('draft', $secondDraft->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_draft_is_offline_and_snapshots_author_page_message_and_link(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $manager = $this->manager();
        Http::fake();
        $this->actingAs($manager)->post($this->endpoint($company, '/drafts'), [
            'message' => 'Mi primer borrador', 'link' => 'https://example.com/noticia',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $draft = FacebookPublication::sole();
        $this->assertSame('draft', $draft->status);
        $this->assertSame($manager->id, $draft->created_by);
        $this->assertSame($connection->id, $draft->facebook_connection_id);
        $this->assertSame('123456', $draft->page_id);
        $this->get($this->endpoint($company))->assertOk()->assertSee('Mi primer borrador');
        Http::assertNothingSent();
    }

    public function test_invalid_draft_content_and_unverified_or_inactive_company_cannot_send(): void
    {
        $company = $this->company();
        Http::fake();
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/drafts'), ['message' => 'Hello'])->assertUnprocessable();
        $connection = $this->connection($company);
        foreach ([['message' => ' '], ['message' => str_repeat('x', 5001)],
            ['message' => 'Hello', 'link' => 'https://user:password@example.com'],
            ['message' => 'Hello', 'link' => 'javascript:alert(1)']] as $payload) {
            $this->postJson($this->endpoint($company, '/drafts'), $payload)->assertUnprocessable();
        }
        $draft = $this->publication($connection);
        $company->update(['status' => 'inactive']);
        $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertStatus(409);
        $this->postJson($this->endpoint($company, '/connection'), ['page_id' => '123456', 'meta_access_token' => 'test-token'])->assertStatus(409);
        $this->postJson($this->endpoint($company, '/verify'))->assertStatus(409);
        $this->postJson($this->endpoint($company, '/drafts'), ['message' => 'Hello'])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_publication_requires_confirmation_and_uses_only_saved_content_once(): void
    {
        $company = $this->company();
        $manager = $this->manager();
        $draft = $this->publication($this->connection($company), $manager);
        $baselineTransactionLevel = DB::transactionLevel();
        Http::fake(function ($request) use ($draft, $baselineTransactionLevel) {
            $this->assertSame('publishing', $draft->fresh()->status);
            $this->assertSame($baselineTransactionLevel, DB::transactionLevel());

            return Http::response(['id' => '123456_789']);
        });
        $endpoint = $this->publishEndpoint($company, $draft);
        $this->actingAs($manager)->postJson($endpoint)->assertUnprocessable();
        $this->postJson($endpoint, ['confirmed' => false])->assertUnprocessable();
        Http::assertNothingSent();
        $this->post($endpoint, ['confirmed' => '1', 'message' => 'Injected replacement', 'link' => 'https://other.test'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($endpoint, ['confirmed' => true])->assertStatus(409);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://graph.facebook.com/v26.0/123456/feed'
            && $request->hasHeader('Authorization', 'Bearer private-page-token')
            && $request->data() === ['message' => $draft->message, 'published' => true,
                'appsecret_proof' => hash_hmac('sha256', 'private-page-token', 'test-app-secret'), 'link' => $draft->link]);
        Http::assertSentCount(1);
        $this->assertSame('published', $draft->fresh()->status);
        $this->assertSame('123456_789', $draft->fresh()->provider_post_id);
        $this->assertSame($manager->id, $draft->fresh()->published_by);
        $this->assertNotNull($draft->fresh()->published_at);
    }

    public function test_changed_destination_or_connection_attention_blocks_old_draft(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $draft = $this->publication($connection);
        Http::fake();
        $this->actingAs($this->manager());
        $connection->update(['page_id' => '999999']);
        $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertStatus(409);
        $connection->update(['page_id' => '123456', 'status' => 'needs_attention']);
        $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertUnprocessable();
        $this->assertSame('draft', $draft->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_timeout_is_uncertain_sanitized_and_cannot_be_retried(): void
    {
        $company = $this->company();
        $draft = $this->publication($this->connection($company));
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('SENSITIVE TOKEN AND PROVIDER BODY');
        });
        $this->actingAs($this->manager())->post($this->publishEndpoint($company, $draft), ['confirmed' => '1'])
            ->assertRedirect()->assertSessionHasErrors('publication');
        $this->assertSame('uncertain', $draft->fresh()->status);
        $this->assertSame(FacebookPageClient::UNCERTAIN, $draft->fresh()->last_error);
        $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertStatus(409);
        $this->assertSame(1, $calls);
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
    }

    public function test_server_failure_malformed_success_and_wrong_post_identity_are_uncertain(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        Http::fakeSequence()->push(['error' => ['code' => 2, 'message' => 'SENSITIVE']], 503)
            ->push(['success' => true])->push(['id' => '999999_123'])->push('', 302, ['Location' => 'https://other.test']);
        $this->actingAs($this->manager());
        foreach (range(1, 4) as $attempt) {
            $draft = $this->publication($connection);
            $this->post($this->publishEndpoint($company, $draft), ['confirmed' => '1'])->assertRedirect()->assertSessionHasErrors('publication');
            $this->assertSame('uncertain', $draft->fresh()->status);
            $this->assertNull($draft->fresh()->provider_post_id);
            $this->assertStringNotContainsString('SENSITIVE', $draft->fresh()->last_error);
            $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertStatus(409);
        }
        Http::assertSentCount(4);
    }

    public function test_graph_auth_rejection_marks_failed_and_connection_needs_attention_without_leaking(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $draft = $this->publication($connection);
        Http::fake(['*' => Http::response(['error' => ['code' => 190, 'message' => 'SENSITIVE TOKEN']], 400)]);
        $this->actingAs($this->manager())->post($this->publishEndpoint($company, $draft), ['confirmed' => '1'])
            ->assertRedirect()->assertSessionHasErrors('publication');
        $this->assertSame('failed', $draft->fresh()->status);
        $this->assertSame('needs_attention', $connection->fresh()->status);
        $this->assertSame(FacebookPageClient::INVALID_TOKEN, $connection->fresh()->last_error);
        $this->assertSame(FacebookPageClient::INVALID_TOKEN, $draft->fresh()->last_error);
        $this->postJson($this->publishEndpoint($company, $draft), ['confirmed' => true])->assertStatus(409);
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
        Http::assertSentCount(1);
    }

    public function test_explicit_verification_can_restore_attention_connection_and_updates_metadata(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        Http::fakeSequence()->push(['error' => ['code' => 190, 'message' => 'SENSITIVE']], 400)
            ->push(['id' => '123456', 'name' => 'Nombre actualizado', 'category' => 'Business']);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/verify'))->assertRedirect()->assertSessionHasErrors('connection');
        $this->assertSame('needs_attention', $connection->fresh()->status);
        $this->post($this->endpoint($company, '/verify'))->assertRedirect();
        $this->assertSame('connected', $connection->fresh()->status);
        $this->assertNull($connection->fresh()->last_error);
        $this->assertSame('Nombre actualizado', $company->fresh()->channels['facebook']['account_name']);
        Http::assertSentCount(2);
    }

    public function test_connection_cannot_be_replaced_during_a_reserved_publication(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $draft = $this->publication($connection);
        $draft->update(['status' => 'publishing']);
        Http::fake(['*' => Http::response(['id' => '999999', 'name' => 'Other page', 'category' => 'Business'])]);
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/connection'), [
            'page_id' => '999999', 'meta_access_token' => 'other-private-token',
        ])->assertStatus(409);
        $this->assertSame('123456', $connection->fresh()->page_id);
        $this->assertSame('private-page-token', $connection->fresh()->page_access_token);
    }

    public function test_text_only_publication_omits_link_and_app_proof_when_no_secret_is_configured(): void
    {
        config(['whatsapp.app_secret' => null]);
        $company = $this->company();
        $draft = $this->publication($this->connection($company));
        $draft->update(['link' => null]);
        Http::fake(['*' => Http::response(['id' => '123456_777'])]);
        $this->actingAs($this->manager())->post($this->publishEndpoint($company, $draft), ['confirmed' => '1'])->assertRedirect();
        Http::assertSent(fn ($request) => $request->data() === ['message' => $draft->message, 'published' => true]);
    }

    public function test_legacy_form_cannot_replace_verified_page_metadata_and_dashboard_omits_secret(): void
    {
        $company = $this->company();
        $this->connection($company);
        $company->update(['channels' => ['facebook' => ['account_name' => 'Verified page', 'account_identifier' => '123456']]]);
        Http::fake();
        $this->actingAs($this->manager())->postJson('/marketing/companies/'.$company->id.'/channels/facebook', [
            'account_name' => 'Unverified replacement', 'account_identifier' => '999999',
        ])->assertUnprocessable();
        $this->assertSame('123456', $company->fresh()->channels['facebook']['account_identifier']);
        $response = $this->get('/marketing?company_id='.$company->id.'&campaign_id=all&tab=channels')->assertOk();
        $this->assertArrayNotHasKey('page_access_token', $response->viewData('facebookConnection')->getAttributes());
        $response->assertDontSee('private-page-token');
        Http::assertNothingSent();
    }

    public function test_system_import_verifies_the_selected_page_and_stores_only_its_derived_token(): void
    {
        $company = $this->company();
        Http::fakeSequence()
            ->push(['id' => '123456', 'name' => 'Unverified label', 'access_token' => 'derived-private-page-token'])
            ->push(['id' => '123456', 'name' => 'Verified page name', 'category' => 'Business']);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'page_id' => '123456', 'meta_access_token' => 'private-system-user-token', 'credential_type' => 'system',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertDontSee('private-system-user-token')->assertDontSee('derived-private-page-token');

        $connection = FacebookConnection::sole();
        $this->assertSame('derived-private-page-token', $connection->page_access_token);
        $this->assertSame('Verified page name', $connection->page_name);
        $this->assertSame('connected', $connection->status);
        $this->assertNotNull($connection->verified_at);
        $this->assertSame('Verified page name', $company->fresh()->channels['facebook']['account_name']);
        $this->assertArrayNotHasKey('page_access_token', $connection->toArray());
        foreach (['private-system-user-token', 'derived-private-page-token'] as $secret) {
            $this->assertStringNotContainsString($secret, DB::table('facebook_connections')->value('page_access_token'));
            $this->assertStringNotContainsString($secret, json_encode($company->fresh()->channels));
            $this->assertStringNotContainsString($secret, json_encode(session()->all()));
        }
        Http::assertSentCount(2);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
        foreach ($requests as $request) {
            $this->assertSame('GET', $request->method());
            $this->assertStringNotContainsString('private-system-user-token', $request->url());
            $this->assertStringNotContainsString('derived-private-page-token', $request->url());
        }
        $this->assertStringStartsWith('https://graph.facebook.com/v26.0/123456?', $requests[0]->url());
        $this->assertTrue($requests[0]->hasHeader('Authorization', 'Bearer private-system-user-token'));
        $this->assertSame('id,name,access_token', $requests[0]['fields']);
        $this->assertSame(hash_hmac('sha256', 'private-system-user-token', 'test-app-secret'), $requests[0]['appsecret_proof']);
        $this->assertStringStartsWith('https://graph.facebook.com/v26.0/me?', $requests[1]->url());
        $this->assertTrue($requests[1]->hasHeader('Authorization', 'Bearer derived-private-page-token'));
        $this->assertSame('id,name,category', $requests[1]['fields']);
        $this->assertSame(hash_hmac('sha256', 'derived-private-page-token', 'test-app-secret'), $requests[1]['appsecret_proof']);
        $response = $this->get($this->endpoint($company))->assertOk()->assertDontSee('private-system-user-token')->assertDontSee('derived-private-page-token');
        $this->assertArrayNotHasKey('page_access_token', $response->viewData('connection')->getAttributes());
    }

    public function test_system_import_rejection_is_sanitized_and_preserves_the_existing_connection(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $ciphertext = $connection->getRawOriginal('page_access_token');
        Http::fakeSequence()->push(['error' => ['code' => 190, 'message' => 'SENSITIVE PROVIDER RESPONSE']], 400)
            ->push(['error' => ['code' => 2, 'message' => 'SENSITIVE PROVIDER RESPONSE']], 503)
            ->push('', 302, ['Location' => 'https://other.test']);
        $this->actingAs($this->manager());
        foreach (range(1, 3) as $attempt) {
            $this->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'SENSITIVE-SYSTEM-TOKEN', 'credential_type' => 'system',
            ])->assertRedirect()->assertSessionHasErrors('meta_access_token');
            $this->assertSame($ciphertext, $connection->fresh()->getRawOriginal('page_access_token'));
            $this->assertSame('connected', $connection->fresh()->status);
            $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
            $this->assertArrayNotHasKey('meta_access_token', session('_old_input', []));
        }
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
        Http::assertSentCount(3);
    }

    public function test_system_import_rejects_wrong_or_non_string_page_identity_before_verifying_token(): void
    {
        $company = $this->company();
        Http::fakeSequence()->push(['id' => '999999', 'access_token' => 'derived-page-token'])
            ->push(['id' => 123456, 'access_token' => 'derived-page-token']);
        $this->actingAs($this->manager());
        foreach (range(1, 2) as $attempt) {
            $this->postJson($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'private-system-token', 'credential_type' => 'system',
            ])->assertUnprocessable()->assertJsonValidationErrors('meta_access_token')->assertDontSee('derived-page-token');
        }
        $this->assertDatabaseCount('facebook_connections', 0);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/me?'));
    }

    public function test_system_import_rejects_missing_or_invalid_derived_tokens_before_second_request(): void
    {
        $company = $this->company();
        $responses = [[], ['access_token' => null], ['access_token' => ['invalid']], ['access_token' => ''],
            ['access_token' => 'bad token'], ['access_token' => "bad\r\nHeader"], ['access_token' => 'bad|token'],
            ['access_token' => str_repeat('A', 8193)]];
        $sequence = Http::fakeSequence();
        foreach ($responses as $response) {
            $sequence->push(['id' => '123456'] + $response);
        }
        $this->actingAs($this->manager());
        foreach ($responses as $response) {
            $this->postJson($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'private-system-token', 'credential_type' => 'system',
            ])->assertUnprocessable()->assertJsonValidationErrors('meta_access_token');
        }
        $this->assertDatabaseCount('facebook_connections', 0);
        Http::assertSentCount(count($responses));
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/me?'));
    }

    public function test_system_import_rejects_mismatched_derived_identity_and_unchanged_non_page_token(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $ciphertext = $connection->getRawOriginal('page_access_token');
        Http::fakeSequence()->push(['id' => '123456', 'access_token' => 'SENSITIVE-DERIVED-TOKEN'])
            ->push(['id' => '999999', 'name' => 'Wrong page', 'category' => 'Business'])
            ->push(['id' => '123456', 'access_token' => 'SENSITIVE-SYSTEM-TOKEN'])
            ->push(['id' => '999999', 'name' => 'System user']);
        $this->actingAs($this->manager());
        foreach (range(1, 2) as $attempt) {
            $this->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'SENSITIVE-SYSTEM-TOKEN', 'credential_type' => 'system',
            ])->assertRedirect()->assertSessionHasErrors('meta_access_token');
            $this->assertSame($ciphertext, $connection->fresh()->getRawOriginal('page_access_token'));
            $this->assertSame('connected', $connection->fresh()->status);
            $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
        }
        Http::assertSentCount(4);
    }

    public function test_invalid_credential_type_never_calls_meta(): void
    {
        $company = $this->company();
        Http::fake();
        $this->actingAs($this->manager());
        foreach (['user', '', null, ['system']] as $type) {
            $this->postJson($this->endpoint($company, '/connection'), [
                'page_id' => '123456', 'meta_access_token' => 'SENSITIVE-SYSTEM-TOKEN', 'credential_type' => $type,
            ])->assertUnprocessable()->assertJsonValidationErrors('credential_type')->assertDontSee('SENSITIVE');
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('facebook_connections', 0);
    }

    public function test_system_import_transport_failure_is_sanitized_without_retry(): void
    {
        $company = $this->company();
        $connection = $this->connection($company);
        $ciphertext = $connection->getRawOriginal('page_access_token');
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('SENSITIVE PROVIDER BODY AND TOKEN');
        });
        $this->actingAs($this->manager())->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
            'page_id' => '123456', 'meta_access_token' => 'SENSITIVE-SYSTEM-TOKEN', 'credential_type' => 'system',
        ])->assertRedirect()->assertSessionHasErrors('meta_access_token');
        $this->assertSame(1, $calls);
        $this->assertSame($ciphertext, $connection->fresh()->getRawOriginal('page_access_token'));
        $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
    }

    public function test_explicit_page_credential_type_retains_direct_page_verification(): void
    {
        $company = $this->company();
        Http::fake(['*' => Http::response(['id' => '123456', 'name' => 'Direct page', 'category' => 'Business'])]);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'page_id' => '123456', 'meta_access_token' => 'private-direct-page-token', 'credential_type' => 'page',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('private-direct-page-token', FacebookConnection::sole()->page_access_token);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/me?'));
    }
}
