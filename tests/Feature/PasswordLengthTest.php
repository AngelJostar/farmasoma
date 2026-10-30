<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordLengthTest extends TestCase
{
    use RefreshDatabase;

    private const TEN_CHAR_PASSWORD = 'Abcdef123!';

    private const NINE_CHAR_PASSWORD = 'Abcde123!';

    private function signInAsAdmin(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'password-test-admin',
            'role' => 'superadmin',
            'active' => true,
        ]));
    }

    private function editableUser(): User
    {
        return User::factory()->create([
            'username' => 'password-test-viewer',
            'password' => 'Original-password12!',
            'role' => 'viewer',
            'active' => true,
        ]);
    }

    private function formData(string $password, string $username = 'new-password-user'): array
    {
        return [
            'name' => 'Usuario de prueba',
            'username' => $username,
            'role' => 'viewer',
            'active' => 1,
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    public function test_create_and_edit_forms_display_the_ten_character_minimum(): void
    {
        $this->signInAsAdmin();
        $user = $this->editableUser();

        foreach (['/marketing/users/create', '/marketing/users/'.$user->id.'/edit'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('minlength="10"', false)
                ->assertSee('Mínimo 10 caracteres.');
        }
    }

    public function test_a_user_can_be_created_with_exactly_ten_password_characters(): void
    {
        $this->signInAsAdmin();

        $this->post('/marketing/users', $this->formData(self::TEN_CHAR_PASSWORD))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('marketing.users.index'));

        $user = User::where('username', 'new-password-user')->firstOrFail();
        $this->assertTrue(Hash::check(self::TEN_CHAR_PASSWORD, $user->password));
    }

    public function test_creating_a_user_rejects_nine_password_characters(): void
    {
        $this->signInAsAdmin();

        $this->post('/marketing/users', $this->formData(self::NINE_CHAR_PASSWORD))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => 'new-password-user']);
    }

    public function test_a_password_can_be_changed_to_exactly_ten_characters(): void
    {
        $this->signInAsAdmin();
        $user = $this->editableUser();

        $this->put('/marketing/users/'.$user->id, $this->formData(self::TEN_CHAR_PASSWORD, $user->username))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('marketing.users.index'));

        $this->assertTrue(Hash::check(self::TEN_CHAR_PASSWORD, $user->fresh()->password));
    }

    public function test_changing_a_password_to_nine_characters_keeps_the_existing_password(): void
    {
        $this->signInAsAdmin();
        $user = $this->editableUser();
        $originalHash = $user->password;

        $this->put('/marketing/users/'.$user->id, $this->formData(self::NINE_CHAR_PASSWORD, $user->username))
            ->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_editing_with_an_empty_password_preserves_the_existing_password(): void
    {
        $this->signInAsAdmin();
        $user = $this->editableUser();
        $originalHash = $user->password;

        $this->put('/marketing/users/'.$user->id, $this->formData('', $user->username))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('marketing.users.index'));

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_account_command_creates_a_user_with_exactly_ten_password_characters(): void
    {
        $this->artisan('farmasoma:account', [
            'username' => 'command-password-user',
            '--password' => self::TEN_CHAR_PASSWORD,
            '--role' => 'viewer',
        ])->assertExitCode(0);

        $user = User::where('username', 'command-password-user')->firstOrFail();
        $this->assertTrue(Hash::check(self::TEN_CHAR_PASSWORD, $user->password));
    }

    public function test_account_command_changes_a_password_to_exactly_ten_characters(): void
    {
        $user = $this->editableUser();

        $this->artisan('farmasoma:account', [
            'username' => $user->username,
            '--password' => self::TEN_CHAR_PASSWORD,
            '--role' => 'viewer',
        ])->assertExitCode(0);

        $this->assertTrue(Hash::check(self::TEN_CHAR_PASSWORD, $user->fresh()->password));
    }

    public function test_account_command_rejects_creating_a_user_with_nine_password_characters(): void
    {
        foreach ([self::NINE_CHAR_PASSWORD, str_repeat('é', 9)] as $password) {
            $this->artisan('farmasoma:account', [
                'username' => 'command-password-user',
                '--password' => $password,
                '--role' => 'viewer',
            ])->assertExitCode(1);

            $this->assertDatabaseMissing('users', ['username' => 'command-password-user']);
        }
    }

    public function test_account_command_rejects_nine_characters_without_changing_an_existing_password(): void
    {
        $user = $this->editableUser();
        $originalHash = $user->password;

        foreach ([self::NINE_CHAR_PASSWORD, str_repeat('é', 9)] as $password) {
            $this->artisan('farmasoma:account', [
                'username' => $user->username,
                '--password' => $password,
                '--role' => 'viewer',
            ])->assertExitCode(1);

            $this->assertSame($originalHash, $user->fresh()->password);
        }
    }
}
