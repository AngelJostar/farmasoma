<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeLoginTest extends TestCase
{
    use RefreshDatabase;

    private function account(): User
    {
        return User::factory()->create(['username' => 'modal-user', 'password' => 'Modal-password12!', 'active' => true, 'role' => 'superadmin']);
    }

    public function test_login_page_opens_the_only_login_form_on_home(): void
    {
        $this->get('/login')->assertRedirect(route('home', ['login' => 1]));
        $this->get('/?login=1')->assertOk()->assertSee('data-login-open="1"', false)->assertSee('action="/"', false)->assertDontSee('login-layout');
        $this->post('/login', [])->assertStatus(405);
    }

    public function test_protected_pages_open_home_modal_and_keep_intended_destination(): void
    {
        $user = $this->account();
        $destination = route('marketing.leads.index');
        $this->get($destination)->assertRedirect(route('home', ['login' => 1]));
        $this->get('/?login=1')->assertOk();
        $this->post('/', ['username' => '  MODAL-USER  ', 'password' => 'Modal-password12!'])->assertRedirect($destination);
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_reopens_modal_with_error_without_flashing_password(): void
    {
        $this->account();
        $response = $this->from('/')->post('/', ['username' => 'modal-user', 'password' => 'wrong-password']);
        $response->assertRedirect(route('home', ['login' => 1]))->assertSessionHasErrors('username')->assertSessionHasInput('username', 'modal-user')->assertSessionMissing('_old_input.password');
        $this->followRedirects($response)->assertOk()->assertSee('data-login-open="1"', false)->assertSee('Usuario o contraseña incorrectos.');
        $this->assertGuest();
    }

    public function test_missing_fields_return_to_home_modal(): void
    {
        $this->from('/login')->post('/', ['username' => 'modal-user'])->assertRedirect(route('home', ['login' => 1]))->assertSessionHasErrors('password');
    }

    public function test_active_session_goes_to_panel_instead_of_returning_silently_home(): void
    {
        $user = $this->account();
        $this->actingAs($user)->get('/')->assertOk()->assertSee('Abrir panel de marketing')->assertDontSee('id="login-form"', false);
        $this->get('/login')->assertRedirect(route('marketing.dashboard'));
        $this->post('/', ['username' => 'modal-user', 'password' => 'Modal-password12!'])->assertRedirect(route('marketing.dashboard'));
    }

    public function test_home_with_csrf_and_account_state_is_not_cached(): void
    {
        $this->get('/')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }
}
