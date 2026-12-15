@extends('layouts.app')

@section('title', 'Request a Facility – UA Facility Management System')
{{-- Guest pages carry their own Back / Venue rates links, so the site's top bar is hidden --}}
@section('no-public-header', true)

@section('content')
@include('layouts.partials.page-kit')
@php
    $minActivityDate = now()->addDays(30)->toDateString(); // same rule as StoreFacilitiesUtilizationRequest
    // Event types guests pick most (the chips only prefill the purpose text)
    $eventTypes = ['Seminar', 'Meeting', 'Workshop', 'Assembly', 'Sports event', 'Celebration', 'Program'];
@endphp

<div class="pk-page pr">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.webp') }}')">
        <div>
            <h1>Request a Facility</h1>
            <p class="pk-hero-sub">No account needed. Fill in your details, pick a venue and date, then use your ticket code to track your request and complete payment after approval.</p>
        </div>
        <div class="pk-hero-actions">
            {{-- No top bar on this page: just a way back --}}
            <a href="{{ route('public.guest') }}" class="pk-btn-ghost" id="pr-back">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                Exit form
            </a>
            <a href="{{ route('public.rates') }}" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>
                Venue rates
            </a>
        </div>
    </section>

    {{-- Official UA Header --}}
    <div class="ga-mast pr-mast">
        <img src="{{ asset('img/facilities/UA-logo.png') }}" alt="University of Antique seal">
        <div class="pr-mast-id">
            <p>Republic of the Philippines</p>
            <strong>UNIVERSITY OF ANTIQUE</strong>
            <p>Sibalom, Antique</p>
            <p class="ga-form-title">Application Form for Facilities Rental</p>
        </div>
        {{-- Paper-form references; display only (nothing here is submitted) --}}
        <dl class="pr-mast-meta">
            <div><dt>Form</dt><dd>GSU-FM-004 · Rev.0 / 03-26-26</dd></div>
            <div><dt>Ctrl. No.</dt><dd class="is-muted">Assigned after submission</dd></div>
            <div><dt>Date of Application</dt><dd>{{ date('F j, Y') }}</dd></div>
        </dl>
    </div>


    <div class="pk-form-layout">
        <form method="POST" action="{{ route('public.request.store') }}" enctype="multipart/form-data" class="pk-form-card" id="rental-form" data-form-wizard>
            @include('partials.form-errors', ['form' => 'rental-form'])
            @csrf
            <div class="pr-trap" aria-hidden="true"><label for="website">Website</label><input type="text" name="website" id="website" tabindex="-1" autocomplete="off"></div>

            {{-- Applicant --}}
            <div class="pk-step" data-request-applicant-step>
                <span class="pk-step-num">01</span>
                <div>
                    <h2>Applicant</h2>
                    <p class="pk-step-intro">Enter your contact details. Your ticket code will let you track this request.</p>
                    <div class="pk-grid-2">
                        <div class="pk-field">
                            <label class="pk-label" for="client_name">Full name <span class="pk-req">*</span></label>
                            <input type="text" name="client_name" id="client_name" required maxlength="120" pattern="\p{L}+([ '’\-]\p{L}+)*" title="Use letters, spaces, hyphens, or apostrophes only." autocomplete="name" class="pk-input" value="{{ old('client_name') }}" placeholder="First and last name" @error('client_name') aria-invalid="true" @enderror>
                            @error('client_name')<p class="pr-err">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                            <label class="pk-label" for="contact_number">Contact No. <span class="pk-req">*</span></label>
                            <input type="tel" name="contact_number" id="contact_number" required inputmode="numeric" maxlength="13" pattern="09[0-9]{2}-[0-9]{3}-[0-9]{4}" title="Enter a mobile number in the format 09XX-XXX-XXXX." class="pk-input" autocomplete="tel" value="{{ old('contact_number') }}" placeholder="09XX-XXX-XXXX" aria-describedby="contact-number-help" @error('contact_number') aria-invalid="true" @enderror>
                            @error('contact_number')<p class="pr-err">{{ $message }}</p>@enderror
                            <p class="pk-help" id="contact-number-help">Numbers only, in the format 09XX-XXX-XXXX.</p>
                        </div>
                        <div class="pk-field u-grid-full">
                            @php
                                // Email is typed as name + provider; the hidden #email field is what gets submitted
                                $emailProviders = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com'];
                                [$emailUser, $emailDomain] = array_pad(explode('@', (string) old('email'), 2), 2, '');
                                $emailOther = $emailDomain !== '' && !in_array(strtolower($emailDomain), $emailProviders, true);
                            @endphp
                            <label class="pk-label" for="email_user">Email Address <span class="pk-req">*</span></label>
                            <input type="hidden" name="email" id="email" value="{{ old('email') }}">
                            <div class="pr-email-split">
                                <input type="text" id="email_user" required maxlength="100" pattern="[A-Za-z0-9._%+\-]+" title="Enter the part before the @, like juan.delacruz." autocomplete="username" autocapitalize="none" spellcheck="false" class="pk-input" value="{{ $emailUser }}" placeholder="juan.delacruz" aria-describedby="email-help" @error('email') aria-invalid="true" @enderror>
                                <span class="pr-email-at" aria-hidden="true">@</span>
                                <select id="email_domain" class="pk-input" aria-label="Email provider">
                                    @foreach ($emailProviders as $provider)
                                        <option value="{{ $provider }}" @selected(strtolower($emailDomain) === $provider)>{{ $provider }}</option>
                                    @endforeach
                                    <option value="other" @selected($emailOther)>Other…</option>
                                </select>
                                <input type="text" id="email_domain_other" maxlength="60" pattern="[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+" title="Enter the email provider, like ua.edu.ph." autocapitalize="none" spellcheck="false" class="pk-input pr-email-other" value="{{ $emailOther ? $emailDomain : '' }}" placeholder="e.g., ua.edu.ph" aria-label="Other email provider" @unless ($emailOther) hidden disabled @endunless>
                            </div>
                            @error('email')<p class="pr-err">{{ $message }}</p>@enderror
                            <p class="pk-help" id="email-help">GSU will use this email to reach you about this request and your payment. You'll confirm it with a code on the last step.</p>
                        </div>
                    </div>
                    <div class="u-stack-14 u-mt-14">
                        <div class="pk-field">
                            <label class="pk-label" for="organization">Organization/Agency <span class="pk-req">*</span></label>
                            <input type="text" name="organization" id="organization" required autocomplete="organization" class="pk-input" value="{{ old('organization') }}" placeholder="Company, agency or group you represent" @error('organization') aria-invalid="true" @enderror>
                            <label class="pr-org-na" for="organization-na">
                                <input type="checkbox" name="organization_na" id="organization-na" value="1" @checked(old('organization_na')) aria-controls="organization">
                                <span>Not applicable — I’m booking as an individual</span>
                            </label>
                            <input type="hidden" name="organization" id="organization-na-value" value="N/A" disabled>
                            @error('organization')<p class="pr-err">{{ $message }}</p>@enderror
                        </div>
                        @include('partials.address-fields')
                    </div>
                </div>
            </div>

            @include('partials.request-form.schedule', ['step' => '02', 'defaultFlow' => 'venue_first'])

            @include('partials.request-form.venues', [
                'step' => '03', 'scheduleStep' => 2, 'showRates' => true, 'afterView' => 'public.partials.venue-fee',
                'facilities' => collect($coreFacilities ?? [])->values(),
            ])

            @include('partials.request-form.equipment', ['step' => '04'])

            {{-- Purpose + certification + Noted by --}}
            <div class="pk-step">
                <span class="pk-step-num">05</span>
                <div>
                    <h2>Purpose &amp; certification</h2>
                    <p class="pk-step-intro">Tell GSU what the event is, confirm the use of the venue and name your immediate head.</p>

                    @include('partials.request-form.purpose', ['eventTypes' => $eventTypes, 'placeholder' => 'e.g., Assembly — Barangay general assembly'])

                    <div class="ga-certify">
                        <p>I hereby certify that the venue shall be used solely for the purpose stated herein.</p>
                        <div class="pk-field">
                            <label class="pk-label" for="ga-rep">Client/Representative</label>
                            <input type="text" id="ga-rep" readonly class="pk-input" value="{{ old('client_name') }}" placeholder="Filled in from your name above">
                        </div>
                    </div>
                    <div class="pk-field u-mt-14">
                        <label class="pk-label" for="noted_signatory_custom">Who will note it? (your immediate head) <span class="pk-req">*</span></label>
                        {{-- Guests always name their own head; the server expects noted_signatory_id = custom --}}
                        <input type="hidden" name="noted_signatory_id" value="custom">
                        <label class="pk-check u-mb-8">
                            <input type="checkbox" name="noted_signatory_na" id="noted-signatory-na" value="1" @checked(old('noted_signatory_na'))>
                            <span>Not applicable — use your name as “Noted by”</span>
                        </label>
                        <input type="text" name="noted_signatory_custom" id="noted_signatory_custom" required class="pk-input" autocomplete="name" value="{{ old('noted_signatory_custom') }}" placeholder="Full name" @error('noted_signatory_custom') aria-invalid="true" @enderror>
                        @error('noted_signatory_custom')<p class="pr-err">{{ $message }}</p>@enderror
                        @error('noted_signatory_id')<p class="pr-err">{{ $message }}</p>@enderror
                        <p class="pk-help">Full name of your organization's representative or immediate head.</p>
                    </div>
                </div>
            </div>

            {{-- Payment receipt + supporting documents --}}
            <div class="pk-step">
                <span class="pk-step-num">06</span>
                <div>
                    <h2>Documents</h2>
                    <p class="pk-step-intro">Upload supporting documents with your request. Payment receipt upload becomes available in ticket tracking after GSU approves your request.</p>
                    <label class="pk-drop">
                        <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf" data-empty="JPG, PNG, or PDF, max 10 files, 10MB each">
                        <span class="pk-drop-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/></svg></span>
                        <span><strong>Supporting Documents (Optional)</strong><span class="pk-drop-sub">JPG, PNG, or PDF; max 10 files, 10MB each</span></span>
                    </label>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'attachments'))
                            <p class="pr-err">{{ $messages[0] }}</p>
                        @endif
                    @endforeach
                    <div class="ga-pass" role="note">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v4h1"/></svg>
                        <span><strong>Note:</strong> This permit shall also serve as <strong>GATE PASS</strong> for the organizers.</span>
                    </div>
                    {{-- Email check sits just before submit, so guests describe their request first --}}
                    <div class="pk-field pr-email-confirm">
                        <h3 class="pr-email-confirm-title">Confirm your email</h3>
                        <p class="pk-help">We'll send a 6-digit code to the email from step 1. Enter it here before you submit.</p>
                        <div class="pr-email-code">
                            <button type="button" id="email-code-button" class="pk-btn-outline">Get code</button>
                            <label for="email_verification_code">
                                <span class="pk-label">Verification code <span class="pk-req">*</span></span>
                                <input type="text" name="email_verification_code" id="email_verification_code" required inputmode="numeric" maxlength="6" pattern="[0-9]{6}" title="Enter the 6-digit code from your email." class="pk-input" placeholder="6-digit code" autocomplete="one-time-code" @error('email_verification_code') aria-invalid="true" @enderror>
                            </label>
                            <button type="button" id="email-code-verify" class="pk-btn-outline">Verify</button>
                        </div>
                        <p class="pk-help" id="email-code-status" aria-live="polite"></p>
                        @error('email_verification_code')<p class="pr-err">{{ $message }}</p>@enderror
                    </div>
                    <section class="pr-final-review" aria-labelledby="pr-final-review-title">
                        <h3 id="pr-final-review-title">Review your application</h3>
                        @include('partials.request-form.summary', ['label' => 'Final application summary'])
                        <div class="ga-estimate">
                            <span>Estimated venue total</span>
                            <strong id="sum-total-review">₱ 0.00</strong>
                            <p>Final amount is confirmed by GSU.</p>
                        </div>
                    </section>
                </div>
            </div>

            {{-- Submit Buttons --}}
            <div class="pk-form-actions">
                <a href="{{ route('home') }}" class="pk-btn-outline">Cancel</a>
                <button type="submit" id="submitBtn" class="pk-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/></svg>
                    <span>Submit Application</span>
                </button>
            </div>
        </form>

    </div>
</div>

<script>
(function () {
    const email = document.getElementById('email');
    const status = document.getElementById('email-code-status');
    const button = document.getElementById('email-code-button');
    const verifyButton = document.getElementById('email-code-verify');
    const codeInput = document.getElementById('email_verification_code');
    const emailUser = document.getElementById('email_user');
    const emailDomain = document.getElementById('email_domain');
    const emailOther = document.getElementById('email_domain_other');
    let sendingCode = false;
    let cooldownEmail = '';
    let cooldownUntil = 0;
    let cooldownTimer = null;
    const getCodeButtonText = button?.textContent.trim() || 'Get code';

    // Build the submitted address from name + provider ("Other…" uses the typed provider)
    function syncEmail() {
        const isOther = emailDomain.value === 'other';
        emailOther.hidden = emailOther.disabled = !isOther;
        emailOther.required = isOther;
        const user = emailUser.value.trim(), domain = (isOther ? emailOther.value : emailDomain.value).trim().replace(/^@/, '');
        email.value = user && domain ? `${user}@${domain}` : '';
    }
    function refreshCodeButton() {
        if (!button) return;
        const remaining = email.value.trim().toLowerCase() === cooldownEmail
            ? Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000))
            : 0;
        button.disabled = sendingCode || remaining > 0;
        button.textContent = remaining > 0 ? `Resend in ${remaining}s` : getCodeButtonText;
        if (cooldownTimer && Date.now() >= cooldownUntil) {
            window.clearInterval(cooldownTimer);
            cooldownTimer = null;
            cooldownEmail = '';
        }
    }
    function startCodeCooldown(address, seconds) {
        const duration = Math.ceil(Number(seconds));
        if (!address || !Number.isFinite(duration) || duration <= 0) return;
        cooldownEmail = address.trim().toLowerCase();
        cooldownUntil = Date.now() + duration * 1000;
        if (cooldownTimer) window.clearInterval(cooldownTimer);
        cooldownTimer = window.setInterval(refreshCodeButton, 1000);
        refreshCodeButton();
    }
    // Typing "@" jumps to the provider; pasting or autofilling a whole address splits it into name + provider
    emailUser.addEventListener('input', () => {
        const at = emailUser.value.indexOf('@');
        if (at !== -1) {
            const domain = emailUser.value.slice(at + 1).trim().toLowerCase();
            emailUser.value = emailUser.value.slice(0, at);
            if (domain) {
                const known = [...emailDomain.options].some((o) => o.value === domain);
                emailDomain.value = known ? domain : 'other';
                if (!known) emailOther.value = domain;
            } else {
                emailDomain.focus();
            }
        }
        emailUser.removeAttribute('aria-invalid');
        syncEmail();
        refreshCodeButton();
    });
    emailDomain.addEventListener('change', () => {
        syncEmail();
        refreshCodeButton();
        if (emailDomain.value === 'other') emailOther.focus();
    });
    emailOther.addEventListener('input', () => {
        syncEmail();
        refreshCodeButton();
    });
    syncEmail();
    refreshCodeButton();
    // A code can only go to a complete address; say what's wrong instead of sending a bad request
    function emailReady() {
        syncEmail();
        const bad = [emailUser, emailOther].find((f) => !f.disabled && (!f.value.trim() || !f.checkValidity()));
        if (!bad && email.value) return true;
        status.textContent = emailUser.value.trim() ? 'Enter a complete email address, like juan.delacruz@gmail.com.' : 'Enter your email address first.';
        status.style.color = '#b91c1c';
        (bad || emailUser).setAttribute('aria-invalid', 'true');
        (bad || emailUser).focus();
        return false;
    }
    button?.addEventListener('click', async function () {
        status.style.color = '';
        if (!emailReady()) return;
        const requestedEmail = email.value;
        sendingCode = true;
        refreshCodeButton();
        status.textContent = 'Sending verification code…';
        try {
            const response = await fetch(@json(route('public.request.email-code')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token()),
                },
                body: JSON.stringify({ email: requestedEmail }),
            });
            const data = await response.json();
            status.textContent = response.ok ? 'Verification code sent. Check your email.' : (data.message || 'Could not send the code.');
            const retryAfter = Number(response.headers.get('Retry-After') || data.retry_after || 0);
            if ((response.ok || response.status === 429) && retryAfter > 0) {
                startCodeCooldown(requestedEmail, retryAfter);
            }
        } catch (error) {
            status.textContent = 'Could not send the code. Please try again.';
        } finally {
            sendingCode = false;
            refreshCodeButton();
        }
    });
    verifyButton?.addEventListener('click', async function () {
        status.className = '';
        if (!emailReady()) return;
        if (!/^\d{6}$/.test(codeInput?.value || '')) {
            status.textContent = 'Enter the complete 6-digit code.';
            codeInput?.focus();
            status.style.color = '#b91c1c';
            return;
        }
        verifyButton.disabled = true;
        status.textContent = 'Checking code…';
        status.style.color = '';
        try {
            const response = await fetch(@json(route('public.request.verify-code')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token()),
                },
                body: JSON.stringify({ email: email.value, code: codeInput.value }),
            });
            const data = await response.json();
            status.textContent = data.message || (response.ok ? 'Code verified successfully.' : 'Invalid code.');
            status.style.color = response.ok ? '#047857' : '#b91c1c';
            codeInput.setAttribute('aria-invalid', response.ok ? 'false' : 'true');
        } catch (error) {
            status.textContent = 'Could not verify the code. Please try again.';
            status.style.color = '#b91c1c';
        } finally {
            verifyButton.disabled = false;
        }
    });
})();
</script>
@include('partials.request-form.script', ['formId' => 'rental-form'])
<script>
(function () {
// Back: return to the previous page on this site, otherwise fall back to Guest Access
document.getElementById('pr-back').addEventListener('click', function (e) {
    try {
        if (document.referrer && new URL(document.referrer).origin === location.origin && history.length > 1) {
            e.preventDefault();
            history.back();
        }
    } catch (err) {}
});

// Rental fee estimate: picked venue card × number of days in the chosen range (final amount is confirmed by GSU)
const form = document.getElementById('rental-form');
const organizationField = document.getElementById('organization');
const organizationNa = document.getElementById('organization-na');
const organizationNaValue = document.getElementById('organization-na-value');
const organizationPlaceholder = organizationField.placeholder;
let organizationTyped = '';
function syncOrganizationField() {
    const notApplicable = organizationNa.checked;
    // Greyed out and showing "Not applicable"; what was typed comes back if the box is unticked
    if (notApplicable && !organizationField.disabled) { organizationTyped = organizationField.value; organizationField.value = ''; }
    if (!notApplicable && organizationField.disabled) organizationField.value = organizationTyped;
    organizationField.placeholder = notApplicable ? 'Not applicable — booking as an individual' : organizationPlaceholder;
    organizationField.disabled = notApplicable;
    organizationField.required = !notApplicable;
    organizationNaValue.disabled = !notApplicable;
}
organizationNa.addEventListener('change', syncOrganizationField);
syncOrganizationField();
function selectedVenues() { return Array.from(form.querySelectorAll('input[name="facility_ids[]"]:checked')); }
function bookingDays() {
    const s = form.querySelector('input[name="date_activity"]').value;
    const endInput = form.querySelector('input[name="date_end"]');
    const e = endInput && !endInput.disabled ? endInput.value : '';
    if (!s) return 1;
    if (!e || e <= s) return 1;
    return Math.round((new Date(e + 'T00:00') - new Date(s + 'T00:00')) / 864e5) + 1;
}
const peso = (n) => '₱ ' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function calculateTotal() {
    const persons = parseInt(document.getElementById('number_of_persons').value, 10) || 0;
    const dailyCards = Array.from(form.querySelectorAll('.daily-schedule-card'));
    if (dailyCards.length) {
        const perDay = dailyCards.map(card => {
            const venues = Array.from(card.querySelectorAll('[data-daily-venue]:checked'));
            const fee = venues.reduce((total, venue) => total + (parseFloat(venue.dataset.rentalFee) || 0) * (venue.dataset.perHead ? persons : 1), 0);
            return {
                fee,
                label: card.querySelector('h3').textContent + ': ' + (venues.map(venue => venue.dataset.name).join(', ') || '-'),
            };
        });
        const total = perDay.reduce((sum, day) => sum + day.fee, 0);
        const fees = [...new Set(perDay.map(day => day.fee))];
        document.getElementById('facilityNameCell').textContent = perDay.map(day => day.label).join(' · ');
        document.getElementById('rentalFeeCell').textContent = fees.length === 1 ? peso(fees[0]) : 'Varies';
        document.getElementById('daysCell').textContent = perDay.length;
        document.getElementById('hoursCell').textContent = 'Varies';
        document.getElementById('totalCell').textContent = peso(total);
        return;
    }

    const venues = selectedVenues();
    // Per-head venues (classrooms, ₱50/head a day) are rate × number of persons; the rest are a flat daily rate
    const rentalFee = venues.reduce((total, venue) => total + (parseFloat(venue.dataset.rentalFee) || 0) * (venue.dataset.perHead ? persons : 1), 0);
    const startTime = form.querySelector('input[name="start_time"]').value;
    const endTime = form.querySelector('input[name="end_time"]').value;
    let hours = 0;
    if (startTime && endTime) {
        hours = Math.abs(new Date('2000-01-01 ' + endTime) - new Date('2000-01-01 ' + startTime)) / 36e5;
    }
    const days = bookingDays();
    const total = rentalFee * days;
    document.getElementById('facilityNameCell').textContent = venues.map(venue => venue.dataset.name).join(', ') || '-';
    document.getElementById('rentalFeeCell').textContent = peso(rentalFee);
    document.getElementById('daysCell').textContent = days;
    document.getElementById('hoursCell').textContent = hours.toFixed(1);
    document.getElementById('totalCell').textContent = peso(total);
}
form.addEventListener('input', calculateTotal);
form.addEventListener('change', calculateTotal);
calculateTotal();

// "Client/Representative" mirrors the name typed in step 01
document.getElementById('client_name').addEventListener('input', function () { document.getElementById('ga-rep').value = this.value; });

// The estimate shown beside (and, on small screens, above Submit) follows the fee breakdown
// A slim running line above the buttons keeps the estimate in view on every step, not just the review
const running = document.createElement('p');
running.className = 'pr-running';
running.innerHTML = '<span>Estimated total</span><strong></strong><em></em>';
form.querySelector('.pk-form-actions').before(running);
function syncEstimate() {
    const total = document.getElementById('totalCell').textContent;
    const venue = document.getElementById('facilityNameCell').textContent.trim();
    const days = Number(document.getElementById('daysCell').textContent) || 1;
    document.getElementById('sum-total-review').textContent = total;
    running.querySelector('strong').textContent = total;
    running.querySelector('em').textContent = venue && venue !== '-' ? `${venue} · ${days} ${days === 1 ? 'day' : 'days'}` : 'Pick a venue to see the estimate';
}
form.addEventListener('input', () => setTimeout(syncEstimate));
form.addEventListener('change', () => setTimeout(syncEstimate));
syncEstimate();
})();
</script>
@include('partials.venue-equipment-suggest')
@include('partials.facility-time-availability')
@include('partials.phone-number-mask', ['inputId' => 'contact_number'])
@endsection
