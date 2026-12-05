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

    public function test_email_code_requires_a_valid_email_address(): void
    {
        $this->postJson(route('public.request.email-code'), ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }
}
