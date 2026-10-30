<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FacebookConnection;
use App\Models\InstagramConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramChannelTest extends TestCase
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

    private function company(string $name = 'Instagram company'): Company
    {
        return Company::create(['name' => $name, 'status' => 'active']);
    }

    private function facebook(Company $company, string $pageId = '123456'): FacebookConnection
    {
        return FacebookConnection::create(['company_id' => $company->id, 'page_id' => $pageId,
            'page_name' => 'Linked page', 'page_access_token' => 'private-facebook-page-token',
            'status' => 'connected', 'verified_at' => now()])->fresh();
    }

    private function instagram(FacebookConnection $facebook): InstagramConnection
    {
        return InstagramConnection::create(['company_id' => $facebook->company_id,
            'facebook_connection_id' => $facebook->id, 'page_id' => $facebook->page_id,
            'instagram_user_id' => '987654', 'username' => 'klini.test', 'name' => 'Klini',
            'page_access_token' => 'private-instagram-page-token', 'status' => 'connected', 'verified_at' => now()])->fresh();
    }

    private function endpoint(Company $company, string $suffix = ''): string
    {
        return '/marketing/companies/'.$company->id.'/instagram'.$suffix;
    }

    private function fakeLinked(string $pageId = '123456', string $instagramId = '987654', string $username = 'klini.test'): void
    {
        Http::fakeSequence()->push(['id' => $pageId, 'instagram_business_account' => ['id' => $instagramId]])
            ->push(['id' => $instagramId, 'username' => $username, 'name' => 'Klini']);
    }

    public function test_stored_token_discovers_only_the_current_facebook_page_and_saves_verified_identity(): void
    {
        $company = $this->company();
        $company->update(['channels' => ['whatsapp' => ['account_name' => 'Existing WhatsApp']]]);
        $facebook = $this->facebook($company);
        $facebookBefore = $facebook->getAttributes();
        $this->fakeLinked();
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'page_id' => '999999', 'instagram_user_id' => '888888', 'username' => 'untrusted',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $connection = InstagramConnection::sole();
        $this->assertSame($facebook->id, $connection->facebook_connection_id);
        $this->assertSame('123456', $connection->page_id);
        $this->assertSame('987654', $connection->instagram_user_id);
        $this->assertSame('klini.test', $connection->username);
        $this->assertSame('Klini', $connection->name);
        $this->assertSame('connected', $connection->status);
        $this->assertNotNull($connection->verified_at);
        $this->assertSame('private-facebook-page-token', $connection->page_access_token);
        $this->assertStringNotContainsString('private-', DB::table('instagram_connections')->value('page_access_token'));
        $this->assertArrayNotHasKey('page_access_token', $connection->toArray());
        $this->assertSame($facebookBefore, $facebook->fresh()->getAttributes());
        $channels = $company->fresh()->channels;
        $this->assertSame('987654', $channels['instagram']['account_identifier']);
        $this->assertSame('https://www.instagram.com/klini.test/', $channels['instagram']['profile_url']);
        $this->assertSame('Existing WhatsApp', $channels['whatsapp']['account_name']);
        $this->assertStringNotContainsString('private-', json_encode($channels));
        Http::assertSentCount(2);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertStringStartsWith('https://graph.facebook.com/v26.0/123456?', $requests[0]->url());
        $this->assertSame('id,instagram_business_account', $requests[0]['fields']);
        $this->assertStringStartsWith('https://graph.facebook.com/v26.0/987654?', $requests[1]->url());
        $this->assertSame('id,username,name', $requests[1]['fields']);
        foreach ($requests as $request) {
            $this->assertSame('GET', $request->method());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer private-facebook-page-token'));
            $this->assertSame(hash_hmac('sha256', 'private-facebook-page-token', 'test-app-secret'), $request['appsecret_proof']);
            $this->assertStringNotContainsString('private-', $request->url());
        }
        $view = $this->get($this->endpoint($company))->assertOk()->assertDontSee('private-');
        $this->assertArrayNotHasKey('page_access_token', $view->viewData('connection')->getAttributes());
        $this->assertArrayNotHasKey('page_access_token', $view->viewData('facebookConnection')->getAttributes());
        $this->assertTrue($view->viewData('bindingIsCurrent'));
    }

    public function test_system_import_stores_only_the_derived_page_token_and_never_changes_facebook(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $before = $facebook->getAttributes();
        Http::fakeSequence()->push(['id' => '123456', 'name' => 'Page', 'access_token' => 'private-derived-token'])
            ->push(['id' => '123456', 'name' => 'Page', 'category' => 'Business'])
            ->push(['id' => '123456', 'instagram_business_account' => ['id' => '987654']])
            ->push(['id' => '987654', 'username' => 'klini.test', 'name' => 'Klini']);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'credential_type' => 'system', 'meta_access_token' => 'private-system-token', 'page_id' => '999999',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('private-derived-token', InstagramConnection::sole()->page_access_token);
        $this->assertSame($before, $facebook->fresh()->getAttributes());
        $this->assertStringNotContainsString('private-', json_encode(session()->all()));
        $this->assertStringNotContainsString('private-', json_encode($company->fresh()->channels));
        $this->assertStringNotContainsString('private-', DB::table('instagram_connections')->value('page_access_token'));
        Http::assertSentCount(4);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertStringStartsWith('https://graph.facebook.com/v26.0/123456?', $requests[0]->url());
        $this->assertSame('id,name,access_token', $requests[0]['fields']);
        $this->assertTrue($requests[0]->hasHeader('Authorization', 'Bearer private-system-token'));
        foreach ($requests as $index => $request) {
            $token = $index === 0 ? 'private-system-token' : 'private-derived-token';
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.$token));
            $this->assertSame(hash_hmac('sha256', $token, 'test-app-secret'), $request['appsecret_proof']);
            $this->assertStringNotContainsString('private-', $request->url());
        }
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('private-');
    }

    public function test_direct_page_token_must_identify_the_existing_facebook_page(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $before = $facebook->getAttributes();
        Http::fakeSequence()->push(['id' => '123456', 'name' => 'Page', 'category' => 'Business'])
            ->push(['id' => '123456', 'instagram_business_account' => ['id' => '987654']])
            ->push(['id' => '987654', 'username' => 'klini.test']);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/connection'), [
            'credential_type' => 'page', 'meta_access_token' => 'private-new-page-token',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $connection = InstagramConnection::sole();
        $this->assertSame('private-new-page-token', $connection->page_access_token);
        $this->assertNull($connection->name);
        $this->assertSame('@klini.test', $company->fresh()->channels['instagram']['account_name']);
        $this->assertSame($before, $facebook->fresh()->getAttributes());
        Http::assertSentCount(3);
    }

    public function test_wrong_page_token_is_rejected_without_instagram_discovery(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $before = $connection->getAttributes();
        Http::fakeSequence()->push(['id' => '999999', 'name' => 'Other page', 'category' => 'Business']);
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/connection'), [
            'credential_type' => 'page', 'meta_access_token' => 'private-rejected-token',
        ])->assertUnprocessable()->assertJsonValidationErrors('meta_access_token')->assertDontSee('private-');
        $this->assertSame($before, $connection->fresh()->getAttributes());
        Http::assertSentCount(1);
    }

    public function test_missing_malformed_or_mismatched_page_link_is_rejected_before_account_lookup(): void
    {
        $company = $this->company();
        $this->facebook($company);
        $responses = [
            ['id' => '999999', 'instagram_business_account' => ['id' => '987654']],
            ['id' => 123456, 'instagram_business_account' => ['id' => '987654']],
            ['id' => '123456'], ['id' => '123456', 'instagram_business_account' => null],
            ['id' => '123456', 'instagram_business_account' => '987654'],
            ['id' => '123456', 'instagram_business_account' => ['id' => 987654]],
            ['id' => '123456', 'instagram_business_account' => ['id' => '../other']],
            ['id' => '123456', 'instagram_business_account' => ['id' => str_repeat('1', 41)]],
        ];
        $sequence = Http::fakeSequence();
        foreach ($responses as $response) {
            $sequence->push($response);
        }
        $this->actingAs($this->manager());
        foreach ($responses as $response) {
            $this->postJson($this->endpoint($company, '/connection'))->assertUnprocessable()->assertJsonValidationErrors('connection');
        }
        Http::assertSentCount(count($responses));
        $this->assertDatabaseCount('instagram_connections', 0);
        Http::assertNotSent(fn ($request) => ! str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/123456?'));
    }

    public function test_wrong_account_id_or_malformed_username_never_saves_connection(): void
    {
        $company = $this->company();
        $this->facebook($company);
        $identities = [
            ['id' => '111111', 'username' => 'klini.test'],
            ['id' => 987654, 'username' => 'klini.test'],
            ['id' => '987654', 'username' => ''],
            ['id' => '987654', 'username' => '../wrong/account'],
            ['id' => '987654', 'username' => str_repeat('a', 31)],
            ['id' => '987654', 'username' => ['unsafe']],
            ['id' => '987654', 'username' => 'klini.test', 'name' => ['unsafe']],
            ['id' => '987654', 'username' => 'klini.test', 'name' => str_repeat('a', 256)],
        ];
        $sequence = Http::fakeSequence();
        foreach ($identities as $identity) {
            $sequence->push(['id' => '123456', 'instagram_business_account' => ['id' => '987654']])->push($identity);
        }
        $this->actingAs($this->manager());
        foreach ($identities as $identity) {
            $this->postJson($this->endpoint($company, '/connection'))->assertUnprocessable()->assertJsonValidationErrors('connection');
        }
        Http::assertSentCount(count($identities) * 2);
        $this->assertDatabaseCount('instagram_connections', 0);
    }

    public function test_failed_connect_preserves_existing_state_and_does_not_expose_secrets_or_provider_errors(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $before = $connection->getAttributes();
        $facebookBefore = $facebook->getAttributes();
        Http::fakeSequence()->push(['id' => '123456', 'name' => 'Page', 'category' => 'Business'])
            ->push(['error' => ['code' => 190, 'message' => 'SENSITIVE TOKEN AND PROVIDER BODY']], 400);
        $this->actingAs($this->manager())->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
            'credential_type' => 'page', 'meta_access_token' => 'SENSITIVE-TOKEN',
        ])->assertRedirect()->assertSessionHasErrors('connection');
        $this->assertSame($before, $connection->fresh()->getAttributes());
        $this->assertSame($facebookBefore, $facebook->fresh()->getAttributes());
        $this->assertArrayNotHasKey('meta_access_token', session('_old_input', []));
        $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
        $this->get($this->endpoint($company))->assertOk()->assertDontSee('SENSITIVE');
        Http::assertSentCount(2);
    }

    public function test_connect_refuses_to_replace_existing_instagram_account_identity(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $before = $connection->getAttributes();
        $this->fakeLinked('123456', '111111', 'other.account');
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/connection'), [
            'confirmed_account_change' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('connection');
        $this->assertSame($before, $connection->fresh()->getAttributes());
        Http::assertSentCount(2);
    }

    public function test_verify_uses_own_token_and_allows_username_change_for_the_same_account_id(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $beforeToken = $connection->getRawOriginal('page_access_token');
        $facebookBefore = $facebook->getAttributes();
        $this->fakeLinked('123456', '987654', 'new.klini');
        $this->actingAs($this->manager())->post($this->endpoint($company, '/verify'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('new.klini', $connection->fresh()->username);
        $this->assertSame('987654', $connection->fresh()->instagram_user_id);
        $this->assertSame($beforeToken, $connection->fresh()->getRawOriginal('page_access_token'));
        $this->assertSame('https://www.instagram.com/new.klini/', $company->fresh()->channels['instagram']['profile_url']);
        $this->assertSame($facebookBefore, $facebook->fresh()->getAttributes());
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => ! $request->hasHeader('Authorization', 'Bearer private-instagram-page-token'));
    }

    public function test_verify_failure_marks_only_instagram_for_attention_and_retains_credentials_and_identity(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $ciphertext = $connection->getRawOriginal('page_access_token');
        $facebookBefore = $facebook->getAttributes();
        Http::fake(['*' => Http::response(['error' => ['code' => 190, 'message' => 'SENSITIVE ERROR']], 401)]);
        $this->actingAs($this->manager())->post($this->endpoint($company, '/verify'))->assertRedirect()->assertSessionHasErrors('connection');
        $this->assertSame('needs_attention', $connection->fresh()->status);
        $this->assertSame($ciphertext, $connection->fresh()->getRawOriginal('page_access_token'));
        $this->assertSame('987654', $connection->fresh()->instagram_user_id);
        $this->assertStringNotContainsString('SENSITIVE', $connection->fresh()->last_error);
        $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
        $this->assertSame($facebookBefore, $facebook->fresh()->getAttributes());
        Http::assertSentCount(1);
    }

    public function test_verify_refuses_changed_instagram_identity_or_changed_facebook_binding(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $connection = $this->instagram($facebook);
        $this->fakeLinked('123456', '111111', 'other.account');
        $this->actingAs($this->manager())->post($this->endpoint($company, '/verify'))->assertRedirect()->assertSessionHasErrors('connection');
        $this->assertSame('987654', $connection->fresh()->instagram_user_id);
        $this->assertSame('needs_attention', $connection->fresh()->status);
        Http::assertSentCount(2);

        $facebook->update(['page_id' => '222222']);
        Http::fake();
        $this->post($this->endpoint($company, '/verify'))->assertRedirect()->assertSessionHasErrors('connection');
        Http::assertNothingSent();
        $this->assertSame('123456', $connection->fresh()->page_id);
        $this->assertSame('needs_attention', $connection->fresh()->status);
    }

    public function test_access_company_activity_and_verified_facebook_are_required(): void
    {
        $company = $this->company();
        Http::fake();
        $this->actingAs($this->manager('viewer'))->get($this->endpoint($company))->assertForbidden();
        foreach (['/connection', '/verify'] as $suffix) {
            $this->postJson($this->endpoint($company, $suffix))->assertForbidden();
        }
        $this->actingAs($this->manager());
        foreach (['/connection', '/verify'] as $suffix) {
            $this->postJson($this->endpoint($company, $suffix))->assertUnprocessable()->assertJsonValidationErrors('connection');
        }
        $facebook = $this->facebook($company);
        $this->instagram($facebook);
        $facebook->update(['status' => 'needs_attention']);
        $this->postJson($this->endpoint($company, '/connection'))->assertUnprocessable();
        $facebook->update(['status' => 'connected', 'verified_at' => null]);
        $this->postJson($this->endpoint($company, '/verify'))->assertUnprocessable();
        $company->update(['status' => 'inactive']);
        foreach (['/connection', '/verify'] as $suffix) {
            $this->postJson($this->endpoint($company, $suffix))->assertStatus(409);
        }
        Http::assertNothingSent();
    }

    public function test_invalid_credential_inputs_fail_before_http_and_never_flash_token(): void
    {
        $company = $this->company();
        $this->facebook($company);
        Http::fake();
        $this->actingAs($this->manager());
        foreach (['other', null, '', ['stored']] as $type) {
            $this->postJson($this->endpoint($company, '/connection'), [
                'credential_type' => $type, 'meta_access_token' => 'SENSITIVE-TOKEN',
            ])->assertUnprocessable()->assertJsonValidationErrors('credential_type')->assertDontSee('SENSITIVE');
        }
        foreach (['system', 'page'] as $type) {
            $this->postJson($this->endpoint($company, '/connection'), ['credential_type' => $type])
                ->assertUnprocessable()->assertJsonValidationErrors('meta_access_token');
        }
        $this->from($this->endpoint($company))->post($this->endpoint($company, '/connection'), [
            'credential_type' => 'system', 'meta_access_token' => "SENSITIVE\r\nTOKEN",
        ])->assertSessionHasErrors('meta_access_token');
        $this->assertArrayNotHasKey('meta_access_token', session('_old_input', []));
        $this->assertStringNotContainsString('SENSITIVE', json_encode(session()->all()));
        Http::assertNothingSent();
    }

    public function test_route_company_controls_view_and_connection_even_with_another_query_scope(): void
    {
        $first = $this->company('First');
        $firstFacebook = $this->facebook($first);
        $second = $this->company('Second');
        $secondFacebook = $this->facebook($second, '222222');
        $secondInstagram = $this->instagram($secondFacebook);
        $this->actingAs($this->manager())->get($this->endpoint($first).'?company_id='.$second->id)
            ->assertOk()->assertViewHas('company', fn ($company) => $company->id === $first->id)
            ->assertViewHas('connection', null)
            ->assertViewHas('facebookConnection', fn ($facebook) => $facebook->id === $firstFacebook->id)
            ->assertViewHas('scope', ['company_id' => $first->id, 'campaign_id' => 'all']);
        $before = $secondInstagram->getAttributes();
        $this->fakeLinked();
        $this->post($this->endpoint($first, '/connection').'?company_id='.$second->id,
            ['company_id' => $second->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($before, $secondInstagram->fresh()->getAttributes());
        $this->assertSame($firstFacebook->id, InstagramConnection::where('company_id', $first->id)->sole()->facebook_connection_id);
    }

    public function test_changed_facebook_credentials_or_status_during_verification_prevent_save(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $this->actingAs($this->manager());
        foreach (['token', 'status'] as $change) {
            $facebook->update(['status' => 'connected']);
            $calls = 0;
            Http::swap(new HttpFactory());
            Http::preventStrayRequests();
            Http::fake(function () use ($facebook, $change, &$calls) {
                $calls++;
                if ($calls === 1) {
                    $facebook->update($change === 'token' ? ['page_access_token' => 'rotated-private-token'] : ['status' => 'needs_attention']);
                    return Http::response(['id' => '123456', 'instagram_business_account' => ['id' => '987654']]);
                }
                return Http::response(['id' => '987654', 'username' => 'klini.test']);
            });
            $this->postJson($this->endpoint($company, '/connection'))->assertStatus(409);
            $this->assertDatabaseCount('instagram_connections', 0);
            $this->assertSame(2, $calls);
        }
    }

    public function test_concurrent_instagram_creation_is_not_replaced_by_initial_connect(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $calls = 0;
        Http::fake(function () use ($facebook, &$calls) {
            $calls++;
            if ($calls === 1) {
                $this->instagram($facebook)->update(['username' => 'concurrent.account']);
                return Http::response(['id' => '123456', 'instagram_business_account' => ['id' => '987654']]);
            }
            return Http::response(['id' => '987654', 'username' => 'klini.test']);
        });
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/connection'))->assertStatus(409);
        $this->assertSame('concurrent.account', InstagramConnection::sole()->username);
        $this->assertSame('private-instagram-page-token', InstagramConnection::sole()->page_access_token);
    }

    public function test_concurrent_instagram_token_update_is_not_overwritten_by_failed_verification(): void
    {
        $company = $this->company();
        $connection = $this->instagram($this->facebook($company));
        Http::fake(function () use ($connection) {
            $connection->update(['page_access_token' => 'newer-private-token']);
            return Http::response(['error' => ['code' => 190]], 400);
        });
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/verify'))->assertStatus(409);
        $this->assertSame('connected', $connection->fresh()->status);
        $this->assertSame('newer-private-token', $connection->fresh()->page_access_token);
        $this->assertNull($connection->fresh()->last_error);
    }

    public function test_transport_failures_and_redirects_are_sanitized_without_automatic_retry(): void
    {
        $company = $this->company();
        $this->facebook($company);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('SENSITIVE TOKEN AND ERROR');
        });
        $this->actingAs($this->manager())->postJson($this->endpoint($company, '/connection'))
            ->assertUnprocessable()->assertJsonValidationErrors('connection')->assertDontSee('SENSITIVE');
        $this->assertSame(1, $calls);
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://example.com/untrusted'])]);
        $this->postJson($this->endpoint($company, '/connection'))->assertUnprocessable();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('instagram_connections', 0);
    }

    public function test_dashboard_and_show_never_load_tokens_and_do_not_show_stale_binding_as_verified(): void
    {
        $company = $this->company();
        $facebook = $this->facebook($company);
        $this->instagram($facebook);
        Http::fake();
        $this->actingAs($this->manager());
        $dashboard = $this->get('/marketing?company_id='.$company->id.'&tab=channels')->assertOk()->assertDontSee('private-');
        $this->assertArrayNotHasKey('page_access_token', $dashboard->viewData('instagramConnection')->getAttributes());
        $this->assertArrayNotHasKey('page_access_token', $dashboard->viewData('facebookConnection')->getAttributes());
        foreach (['page', 'status'] as $change) {
            $facebook->update($change === 'page' ? ['page_id' => '222222'] : ['page_id' => '123456', 'status' => 'needs_attention']);
            $this->get('/marketing?company_id='.$company->id.'&tab=channels')->assertOk()->assertDontSee('Cuenta verificada');
            $view = $this->get($this->endpoint($company))->assertOk()->assertViewHas('bindingIsCurrent', false)->assertDontSee('private-');
            $this->assertArrayNotHasKey('page_access_token', $view->viewData('connection')->getAttributes());
        }
        Http::assertNothingSent();
    }

    public function test_legacy_channel_metadata_form_cannot_override_verified_instagram_identity(): void
    {
        $company = $this->company();
        $connection = $this->instagram($this->facebook($company));
        $company->update(['channels' => ['instagram' => ['account_name' => 'Klini', 'account_identifier' => '987654']]]);
        $before = $company->fresh()->channels;
        Http::fake();
        $this->actingAs($this->manager())->postJson('/marketing/companies/'.$company->id.'/channels/instagram', [
            'account_name' => 'Another account', 'account_identifier' => '111111', 'profile_url' => 'https://example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('account_identifier');
        $this->assertSame($before, $company->fresh()->channels);
        $this->assertSame('987654', $connection->fresh()->instagram_user_id);
        Http::assertNothingSent();
    }
}
