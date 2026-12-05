<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UserEmailVerificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_created_accounts_can_enter_their_portal_without_email_verification(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Jamie Example',
            'last_name' => 'Example',
            'email' => 'jamie@example.test',
            'password' => 'Secret#Pass1',
            'password_confirmation' => 'Secret#Pass1',
            'role' => 'college_staff',
            'college_name' => 'CCIS',
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'jamie@example.test')->firstOrFail();
        $this->assertTrue($user->requires_email_verification);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->actingAs($user)->get(route('college.dashboard'))
            ->assertRedirect(route('verification.notice'));

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect(route('college.dashboard'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $resetNotice = Notification::sent($user, ResetPassword::class)->first();
        $this->post(route('password.update'), [
            'token' => $resetNotice->token,
            'email' => $user->email,
            'password' => 'NewSecret#Pass2',
            'password_confirmation' => 'NewSecret#Pass2',
        ])->assertRedirect(route('login'));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewSecret#Pass2', $user->fresh()->password));
    }
}
