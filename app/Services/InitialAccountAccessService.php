<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Password;

class InitialAccountAccessService
{
    public function sendSetupLinks(User $user): void
    {
        if ($user->isGuest()) {
            return;
        }

        $user->forceFill([
            'requires_email_verification' => true,
            'email_verified_at' => null,
        ])->save();
        $user->sendEmailVerificationNotification();

        $token = Password::broker()->createToken($user);
        $user->sendPasswordResetNotification($token);
    }

    public function sendPasswordResetLink(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $user->sendPasswordResetNotification($token);
    }
}
