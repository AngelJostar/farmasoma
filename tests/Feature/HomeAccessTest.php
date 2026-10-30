<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeAccessTest extends TestCase
{
    use RefreshDatabase;

    private function account(): User
    {
        return User::factory()->create([
            'username' => 'home-access-user',
            'password' => 'Home-access12!',
            'role' => 'superadmin',
            'active' => true,
        ]);
    }

    public function test_authenticated_visitors_opening_login_are_sent_to_the_marketing_panel(): void
    {
        $user = $this->account();

        $this->actingAs($user)->get('/login')
            ->assertRedirect(route('marketing.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_authenticated_login_submission_does_not_return_to_the_public_homepage(): void
    {
        $user = $this->account();

        $this->actingAs($user)->from('/')->post('/', [
            'username' => $user->username,
            'password' => 'Home-access12!',
        ])->assertRedirect(route('marketing.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_homepage_links_to_the_panel_without_a_login_modal(): void
    {
        $this->actingAs($this->account())->get('/')
            ->assertOk()
            ->assertSee('href="'.route('marketing.dashboard').'"', false)
            ->assertDontSee('data-open-login', false)
            ->assertDontSee('id="login-dialog"', false)
            ->assertDontSee('id="login-form"', false);
    }

    public function test_guests_have_the_homepage_login_form_and_csrf_field(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-open-login', false)
            ->assertSee('id="login-dialog"', false)
            ->assertSee('id="login-form" method="post" action="'.route('login.store', [], false).'"', false)
            ->assertSee('name="_token"', false);

        $this->assertGuest();
    }

    public function test_a_guest_can_sign_in_from_the_homepage_and_open_the_panel(): void
    {
        $user = $this->account();

        $this->from('/')->post('/', [
            'username' => $user->username,
            'password' => 'Home-access12!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('marketing.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get('/marketing')->assertOk();
    }

    public function test_invalid_homepage_credentials_return_to_the_modal_with_feedback(): void
    {
        $user = $this->account();

        $this->from('/')->post('/', [
            'username' => $user->username,
            'password' => 'Incorrect-password12!',
        ])->assertRedirect(route('home', ['login' => 1]))->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->get('/')
            ->assertOk()
            ->assertSee('data-login-open="1"', false)
            ->assertSee('Usuario o contraseña incorrectos.')
            ->assertSee('value="'.$user->username.'"', false)
            ->assertDontSee('Incorrect-password12!');
    }
}
