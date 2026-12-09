<?php

namespace App\Http\Controllers;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    public function show(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', PasswordRule::min(8)->max(94)->mixedCase()->symbols()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ], [
            'password.min' => 'Password must be at least 8 characters.',
            'password.max' => 'Password must be no more than 94 characters.',
            'password.mixed' => 'Include at least one uppercase and one lowercase letter.',
            'password.symbols' => 'Include at least one symbol, such as ! or #.',
            'password_confirmation.same' => 'Password confirmation does not match.',
        ]);

        $status = Password::reset($validated, function ($user, string $password) {
            abort_if($user->isGuest(), 403);
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been set. You can now sign in.')
            : back()->withInput($request->only('email'))
                ->withErrors(['email' => __($status)]);
    }
}
