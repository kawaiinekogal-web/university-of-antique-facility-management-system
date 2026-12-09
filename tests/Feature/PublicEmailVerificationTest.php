<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicEmailVerificationTest extends TestCase
{
    public function test_email_code_is_generated_for_the_submitted_address_without_exposing_it_in_the_response(): void
    {
        Mail::fake();

        $response = $this->postJson(route('public.request.email-code'), [
            'email' => 'guest@example.test',
        ]);

        $response->assertOk()->assertExactJson(['status' => 'sent']);
        $this->assertSame('guest@example.test', session('guest_email_verification.email'));
        $this->assertMatchesRegularExpression('/^\d{6}$/', session('guest_email_verification.code'));
        $this->assertGreaterThan(now()->timestamp, session('guest_email_verification.expires_at'));
    }

    public function test_email_code_resend_waits_for_the_cooldown_to_expire(): void
    {
        Mail::fake();
        $email = 'cooldown-' . uniqid() . '@example.test';
        $url = route('public.request.email-code');

        $this->postJson($url, ['email' => $email])
            ->assertOk()
            ->assertExactJson(['status' => 'sent'])
            ->assertHeader('Retry-After', '60');
        $originalExpiry = session('guest_email_verification.expires_at');

        $this->postJson($url, ['email' => strtoupper($email)])
            ->assertStatus(429)
            ->assertJsonPath('status', 'cooldown')
            ->assertJsonPath('retry_after', 60);
        $this->assertSame($email, session('guest_email_verification.email'));
        $this->assertSame($originalExpiry, session('guest_email_verification.expires_at'));

        $this->travel(61)->seconds();

        $this->postJson($url, ['email' => $email])
            ->assertOk()
            ->assertExactJson(['status' => 'sent']);
        $this->assertGreaterThan($originalExpiry, session('guest_email_verification.expires_at'));
    }

    public function test_email_code_requires_a_valid_email_address(): void
    {
        $this->postJson(route('public.request.email-code'), ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }
}
