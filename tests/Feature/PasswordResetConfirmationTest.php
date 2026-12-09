<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetConfirmationTest extends TestCase
{
    public function test_mismatched_password_confirmation_has_a_clear_field_error(): void
    {
        $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => 'jamie@example.test',
            'password' => 'NewSecret#Pass2',
            'password_confirmation' => 'DifferentSecret#3',
        ])->assertSessionHasErrors([
            'password_confirmation' => 'Password confirmation does not match.',
        ]);
    }

    public function test_matching_password_confirmation_reaches_the_password_broker(): void
    {
        Password::shouldReceive('reset')
            ->once()
            ->withArgs(fn (array $credentials, $callback) => $credentials['password_confirmation'] === 'NewSecret#Pass2'
                && is_callable($callback))
            ->andReturn(Password::PASSWORD_RESET);

        $this->post(route('password.update'), [
            'token' => 'valid-token',
            'email' => 'jamie@example.test',
            'password' => 'NewSecret#Pass2',
            'password_confirmation' => 'NewSecret#Pass2',
        ])->assertRedirect(route('login'));
    }

    public function test_password_policy_errors_explain_each_failed_requirement(): void
    {
        $resetUrl = route('password.reset', ['token' => 'test-token', 'email' => 'jamie@example.test']);

        $this->from($resetUrl)->post(route('password.update'), [
            'token' => 'test-token',
            'email' => 'jamie@example.test',
            'password' => 'password1',
            'password_confirmation' => 'password1',
        ])->assertRedirect($resetUrl)->assertSessionHasErrors('password');

        $this->get($resetUrl)
            ->assertOk()
            ->assertSee('Include at least one uppercase and one lowercase letter.')
            ->assertSee('Include at least one symbol, such as ! or #.')
            ->assertSee('Password must meet every requirement: 8–94 characters');
    }
}
