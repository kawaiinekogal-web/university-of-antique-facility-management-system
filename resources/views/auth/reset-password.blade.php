@extends('layouts.app')

@section('title', 'Set Password – UA Facility Management System')

@section('content')
<div class="mx-auto max-w-xl px-4 py-10">
    <section class="rounded-2xl border border-neutral-200 bg-white p-6 shadow-sm sm:p-8">
        <p class="text-sm font-semibold uppercase tracking-wide text-neutral-500">Account security</p>
        <h1 class="mt-2 text-2xl font-bold text-neutral-900">Set your password</h1>
        <p class="mt-2 text-sm text-neutral-600">Choose a password only you know to complete your account setup.</p>
        <form method="POST" action="{{ route('password.update') }}" class="mt-6 grid gap-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label class="grid gap-1.5 text-sm font-medium text-neutral-700">
                Email
                <input class="rounded-lg border border-neutral-300 px-3 py-2.5" type="email" name="email" required autocomplete="email" value="{{ old('email', $email) }}">
                @error('email')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="grid gap-1.5 text-sm font-medium text-neutral-700">
                New password
                <input class="rounded-lg border border-neutral-300 px-3 py-2.5" type="password" name="password" required minlength="8" maxlength="94" autocomplete="new-password">
                @error('password')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                <span class="text-xs font-normal text-neutral-500">Use 8–94 characters, with uppercase and lowercase letters and a symbol.</span>
            </label>
            <label class="grid gap-1.5 text-sm font-medium text-neutral-700">
                Confirm password
                <input class="rounded-lg border border-neutral-300 px-3 py-2.5" type="password" name="password_confirmation" required minlength="8" maxlength="94" autocomplete="new-password">
            </label>
            <button type="submit" class="rounded-lg bg-red-900 px-4 py-3 font-semibold text-white hover:bg-red-800">Set password</button>
        </form>
    </section>
</div>
@endsection
