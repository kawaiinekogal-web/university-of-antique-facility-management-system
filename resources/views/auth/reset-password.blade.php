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
            <div class="grid gap-1.5 text-sm font-medium text-neutral-700">
                <label for="password">New password</label>
                <input id="password" class="rounded-lg border border-neutral-300 px-3 py-2.5" type="password" name="password" required minlength="8" maxlength="94" autocomplete="new-password" aria-describedby="password-strength-status password-requirements @if ($errors->has('password')) password-errors @endif" @if ($errors->has('password')) aria-invalid="true" @endif>
                @if ($errors->has('password'))
                    <div id="password-errors" class="text-sm text-red-700" role="alert">
                        @foreach ($errors->get('password') as $message)
                            <p>{{ $message }}</p>
                        @endforeach
                    </div>
                @endif
                <span id="password-requirements" class="text-xs font-normal text-neutral-500">
                    Password must meet every requirement: 8–94 characters, at least one uppercase and one lowercase letter, and at least one symbol (such as ! or #).
                </span>
                <div class="grid gap-2">
                    <div class="flex gap-1" role="progressbar" aria-label="Password requirements met" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0" aria-valuetext="0 of 4 requirements met">
                        @for ($segment = 0; $segment < 4; $segment++)
                            <span data-strength-segment class="h-1.5 flex-1 rounded-full bg-neutral-200 transition-colors"></span>
                        @endfor
                    </div>
                    <p id="password-strength-status" class="text-xs font-normal text-neutral-500" aria-live="polite">Enter a password to check its strength.</p>
                    <ul class="grid gap-1 text-xs font-normal text-neutral-500" aria-label="Password requirements checklist">
                        <li data-password-rule="length" class="flex items-center gap-2"><span data-rule-state aria-hidden="true">○</span><span>8–94 characters</span></li>
                        <li data-password-rule="uppercase" class="flex items-center gap-2"><span data-rule-state aria-hidden="true">○</span><span>One uppercase letter</span></li>
                        <li data-password-rule="lowercase" class="flex items-center gap-2"><span data-rule-state aria-hidden="true">○</span><span>One lowercase letter</span></li>
                        <li data-password-rule="symbol" class="flex items-center gap-2"><span data-rule-state aria-hidden="true">○</span><span>One symbol</span></li>
                    </ul>
                </div>
            </div>
            <label class="grid gap-1.5 text-sm font-medium text-neutral-700">
                Confirm password
                <input class="rounded-lg border border-neutral-300 px-3 py-2.5" type="password" name="password_confirmation" required minlength="8" maxlength="94" autocomplete="new-password" @error('password_confirmation') aria-invalid="true" aria-describedby="password-confirmation-error" @enderror>
                @error('password_confirmation')<span id="password-confirmation-error" class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="rounded-lg bg-red-900 px-4 py-3 font-semibold text-white hover:bg-red-800">Set password</button>
        </form>
    </section>
</div>
<script>
    (() => {
        const password = document.getElementById('password');
        const progress = document.querySelector('[role="progressbar"][aria-label="Password requirements met"]');
        const status = document.getElementById('password-strength-status');
        const segments = Array.from(document.querySelectorAll('[data-strength-segment]'));
        if (!password || !progress || !status) return;

        const rules = {
            length: value => Array.from(value).length >= 8 && Array.from(value).length <= 94,
            uppercase: value => /\p{Lu}/u.test(value),
            lowercase: value => /\p{Ll}/u.test(value),
            symbol: value => /[\p{Z}\p{S}\p{P}]/u.test(value),
        };

        const updateStrength = () => {
            const value = password.value;
            let score = 0;

            Object.entries(rules).forEach(([name, passes]) => {
                const met = passes(value);
                const item = document.querySelector(`[data-password-rule="${name}"]`);
                if (!item) return;
                score += Number(met);
                item.classList.toggle('text-emerald-700', met);
                item.classList.toggle('text-neutral-500', !met);
                item.querySelector('[data-rule-state]').textContent = met ? '✓' : '○';
            });

            segments.forEach((segment, index) => {
                segment.classList.toggle('bg-emerald-500', index < score);
                segment.classList.toggle('bg-neutral-200', index >= score);
            });
            progress.setAttribute('aria-valuenow', String(score));
            progress.setAttribute('aria-valuetext', `${score} of 4 requirements met`);
            status.textContent = !value
                ? 'Enter a password to check its strength.'
                : score === 4
                ? 'All password requirements are met.'
                : `${score} of 4 password requirements met.`;
        };

        password.addEventListener('input', updateStrength);
        updateStrength();
    })();
</script>
@endsection
