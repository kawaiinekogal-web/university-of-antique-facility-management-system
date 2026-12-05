<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class UserEmailVerificationTest extends TestCase
{
    public function test_email_verification_is_required_only_for_accounts_flagged_for_it(): void
    {
        $user = new User;

        $this->assertTrue($user->hasVerifiedEmail());

        $user->requires_email_verification = true;
        $this->assertFalse($user->hasVerifiedEmail());

        $user->email_verified_at = now();
        $this->assertTrue($user->hasVerifiedEmail());
    }
}
