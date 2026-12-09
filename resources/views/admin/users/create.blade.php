@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')
@php
    $roles = [
        'admin'         => ['label' => 'Admin',              'desc' => 'GSU office team',          'icon' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>'],
        'college_staff' => ['label' => 'College Staff',      'desc' => 'Books for a college',      'icon' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>'],
        'org_staff'     => ['label' => 'Organization Staff', 'desc' => 'Books for an org unit',    'icon' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M21.5 20a6.5 6.5 0 00-4-6"/>'],
        // Guests no longer get accounts: they request facilities from the public form on the home page
    ];
    // Same page edits an account when the controller passes $editUser
    $editUser = $editUser ?? null;
    $editing  = (bool) $editUser;
    $isSelf   = $editing && $editUser->id === auth()->id();
    if ($editing && $editUser->role === 'guest') {
        $roles['guest'] = ['label' => 'Guest', 'desc' => 'Legacy external account', 'icon' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>'];
    }
    // ?role=admin (from "Add admin staff") pre-selects the Admin card
    $currentRole = old('role', $editUser?->role ?? (request('role') === 'admin' ? 'admin' : null));
    // Facilities and Repair & Maintenance are access levels under Admin, so those accounts open on the Admin card
    $staffRoles = ['facility_staff', 'maintenance_staff'];
    $currentAccess = old('admin_access', in_array($currentRole, $staffRoles, true) ? $currentRole : 'full');
    if (in_array($currentRole, $staffRoles, true)) {
        $currentRole = 'admin';
    }
    $adminAccess = [
        'full'              => ['label' => 'Full GSU access',      'desc' => 'Every page, users and audit trail'],
        'facility_staff'    => ['label' => 'Facilities',           'desc' => 'Facilities, requests and reservations'],
        'maintenance_staff' => ['label' => 'Repair & Maintenance', 'desc' => 'Repair requests and repair records'],
    ];
    $adminPositions = ['GSU Head', 'Administrative Officer', 'Facilities Coordinator', 'Staff'];
    $collegePositions = ['Dean', 'Program Head', 'Staff', 'College Admin'];
    $orgPositions = ['Governor', 'President', 'Vice Governor', 'Secretary', 'Treasurer', 'Auditor', 'Public Information Officer', 'Org Adviser'];
    $adminPositionValue = (string) ($currentRole === 'admin'
        ? old('position', in_array($editUser?->role, ['admin', 'facility_staff', 'maintenance_staff'], true) ? $editUser->position : '')
        : (in_array($editUser?->role, ['admin', 'facility_staff', 'maintenance_staff'], true) ? $editUser->position : ''));
    $collegePositionValue = (string) ($currentRole === 'college_staff'
        ? old('position', $editUser?->role === 'college_staff' ? $editUser->position : '')
        : ($editUser?->role === 'college_staff' ? $editUser->position : ''));
    $orgPositionValue = (string) ($currentRole === 'org_staff'
        ? old('position', $editUser?->role === 'org_staff' ? $editUser->position : '')
        : ($editUser?->role === 'org_staff' ? $editUser->position : ''));
    $adminPositionChoice = $currentRole === 'admin'
        ? old('admin_position_choice', in_array($adminPositionValue, $adminPositions, true) ? $adminPositionValue : ($adminPositionValue !== '' ? '__other' : ''))
        : (in_array($adminPositionValue, $adminPositions, true) ? $adminPositionValue : ($adminPositionValue !== '' ? '__other' : ''));
    $collegePositionChoice = $currentRole === 'college_staff'
        ? old('college_position_choice', in_array($collegePositionValue, $collegePositions, true) ? $collegePositionValue : ($collegePositionValue !== '' ? '__other' : ''))
        : (in_array($collegePositionValue, $collegePositions, true) ? $collegePositionValue : ($collegePositionValue !== '' ? '__other' : ''));
    $orgPositionChoice = $currentRole === 'org_staff'
        ? old('org_position_choice', in_array($orgPositionValue, $orgPositions, true) ? $orgPositionValue : ($orgPositionValue !== '' ? '__other' : ''))
        : (in_array($orgPositionValue, $orgPositions, true) ? $orgPositionValue : ($orgPositionValue !== '' ? '__other' : ''));
@endphp

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/new-avr.jpg') }}')">
        <div>
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0114 0M19 8v6M16 11h6"/></svg>
                Administration
            </p>
            <h1>{{ $editing ? 'Edit User' : 'Add New User' }}</h1>
            <p class="pk-hero-sub">{{ $editing ? "Update {$editUser->name}'s details, sign-in and role." : 'Create an account and choose what the person can do in the system.' }}</p>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('admin.users.index') }}" class="pk-btn-ghost">
                @if ($editing)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M21.5 20a6.5 6.5 0 00-4-6"/></svg>
                    All users
                @else
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                    Back
                @endif
            </a>
        </div>
    </section>

    @if ($errors->any())
        <div class="ucf-errors" role="alert">
            <strong>Please fix the following:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="ucf">
        <form method="POST" action="{{ $editing ? route('admin.users.update', $editUser) : route('admin.users.store') }}" class="ucf-card" id="user-form">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="ucf-step">
                <span class="ucf-num">01</span>
                <div>
                    <h2>Profile</h2>
                    <p class="ucf-intro">Enter the person's name and contact details for the account.</p>
                    <div class="ucf-fields">
                        <div class="pk-field">
                            <label for="name" class="pk-label">Name <span class="pk-req">*</span></label>
                            <input type="text" name="name" id="name" required maxlength="255" pattern="\p{L}+([ '’\-]\p{L}+)*" title="Use letters, spaces, hyphens, or apostrophes only." class="pk-input" value="{{ old('name', $editUser?->name) }}" autocomplete="off">
                            @error('name')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                            <label for="last_name" class="pk-label">Last name <span class="pk-req">*</span></label>
                            <input type="text" name="last_name" id="last_name" required maxlength="120" pattern="\p{L}+([ '’\-]\p{L}+)*" title="Use letters, spaces, hyphens, or apostrophes only." class="pk-input" value="{{ old('last_name', $editUser?->last_name) }}" autocomplete="family-name">
                            @error('last_name')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                            <label for="email" class="pk-label">Email <span class="pk-req">*</span></label>
                            <input type="email" name="email" id="email" required class="pk-input" value="{{ old('email', $editUser?->email) }}" autocomplete="off" placeholder="name@example.com">
                            <p class="pk-help">The sign-in link is sent here.</p>
                            @error('email')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        @include('layouts.partials.contact-number-input', ['value' => old('contact_number', $editUser?->contact_number)])
                    </div>
                </div>
            </div>

            <div class="ucf-step">
                <span class="ucf-num">02</span>
                <div>
                    <h2>{{ $editing ? 'Password' : 'Secure account setup' }}</h2>
                    @if ($editing)
                        <p class="ucf-intro">Use 8–94 characters with uppercase and lowercase letters and at least one special character. Leave blank to keep the current password.</p>
                    @else
                        <div class="ucf-note">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                            <p>No password needed. The user gets a private email link to verify their address and set a password only they know.</p>
                        </div>
                    @endif
                    @if ($editing)
                    <div class="ucf-fields ucf-password-fields">
                        <div class="pk-field">
                            <label for="password" class="pk-label">{{ $editing ? 'New password' : 'Password' }} @unless ($editing)<span class="pk-req">*</span>@endunless</label>
                            <div class="ucf-pass">
                                <input type="password" name="password" id="password" @unless ($editing) required @endunless minlength="8" maxlength="94" class="pk-input" autocomplete="new-password">
                                <button type="button" class="ucf-eye" data-target="password" aria-label="Show password" aria-pressed="false">
                                    <svg class="is-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="is-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.1A10 10 0 0112 5c6.5 0 10 7 10 7a17 17 0 01-3.2 4.1M6.6 6.6A17 17 0 002 12s3.5 7 10 7a9.7 9.7 0 005.4-1.6"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="pk-field">
                            <label for="password_confirmation" class="pk-label">Confirm {{ $editing ? 'new password' : 'Password' }} @unless ($editing)<span class="pk-req">*</span>@endunless</label>
                            <div class="ucf-pass">
                                <input type="password" name="password_confirmation" id="password_confirmation" @unless ($editing) required @endunless minlength="8" maxlength="94" class="pk-input" autocomplete="new-password">
                                <button type="button" class="ucf-eye" data-target="password_confirmation" aria-label="Show password" aria-pressed="false">
                                    <svg class="is-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="is-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.1A10 10 0 0112 5c6.5 0 10 7 10 7a17 17 0 01-3.2 4.1M6.6 6.6A17 17 0 002 12s3.5 7 10 7a9.7 9.7 0 005.4-1.6"/></svg>
                                </button>
                            </div>
                            <p class="ucf-match" id="pass-match" aria-live="polite"></p>
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            <div class="ucf-step u-border-b-0">
                <span class="ucf-num">03</span>
                <div>
                    <h2>Role <span class="pk-req u-text-danger">*</span></h2>
                    <p class="ucf-intro">{{ $isSelf ? "You can't change the role of your own account." : 'Decides which portal the person lands in.' }}</p>
                    <div class="ucf-roles" role="radiogroup" aria-label="Role">
                        @foreach ($roles as $value => $role)
                            <div class="ucf-role">
                                <input type="radio" name="role" id="role-{{ $value }}" value="{{ $value }}" required {{ $currentRole === $value ? 'checked' : '' }} {{ $isSelf && $value !== 'admin' ? 'disabled' : '' }}>
                                <label for="role-{{ $value }}">
                                    <span class="ucf-role-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $role['icon'] !!}</svg></span>
                                    <strong>{{ $role['label'] }}</strong>
                                    <span class="ucf-role-desc">{{ $role['desc'] }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    {{-- Admin team: access level and title within GSU --}}
                    <div id="admin-field" class="pk-field ucf-unit hidden">
                        <fieldset class="ucf-access">
                            <legend class="pk-label">Access level</legend>
                            <div class="ucf-access-opts">
                                @foreach ($adminAccess as $value => $opt)
                                    <label class="ucf-access-opt">
                                        <input type="radio" name="admin_access" value="{{ $value }}" {{ $currentAccess === $value ? 'checked' : '' }} {{ $isSelf && $value !== 'full' ? 'disabled' : '' }}>
                                        <span><strong>{{ $opt['label'] }}</strong><span>{{ $opt['desc'] }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div data-position-field>
                            <label for="admin_position_choice" class="pk-label">Position in the admin team</label>
                            <select id="admin_position_choice" name="admin_position_choice" class="pk-input" data-position-choice>
                                <option value="">Choose a position</option>
                                @foreach ($adminPositions as $position)
                                    <option value="{{ $position }}" @selected($adminPositionChoice === $position)>{{ $position }}</option>
                                @endforeach
                                <option value="__other" @selected($adminPositionChoice === '__other')>Other (custom title)</option>
                            </select>
                            <input type="hidden" name="position" id="admin_position" data-position-value value="{{ $adminPositionValue }}">
                            <div data-position-custom-wrapper @if ($adminPositionChoice !== '__other') hidden @endif>
                                <label for="admin_position_custom" class="pk-label">Custom title</label>
                                <input type="text" id="admin_position_custom" data-position-custom maxlength="120" class="pk-input" value="{{ $adminPositionChoice === '__other' ? $adminPositionValue : '' }}" placeholder="Enter a custom title">
                            </div>
                        </div>
                        <p class="pk-help">Shown on the Admin team list.</p>
                    </div>

                    <div id="college-field" class="ucf-unit ucf-fields hidden">
                        <div class="pk-field">
                        <label for="college_id" class="pk-label">College <span class="pk-req">*</span></label>
                        <select name="college_id" id="college_id" class="pk-input" required>
                            <option value="">Choose a college</option>
                            @php $selectedCollegeId = old('college_id', $editUser?->college_id ?: $colleges->firstWhere('name', $editUser?->college_name)?->id); @endphp
                            @foreach ($colleges as $college)
                                <option value="{{ $college->id }}" @selected((string) $selectedCollegeId === (string) $college->id) @disabled(!$college->is_active)>{{ $college->name }}{{ $college->is_active ? '' : ' (disabled — choose an active college to move this account)' }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="college_name" id="college_name" value="{{ old('college_name', $editUser?->college_name) }}">
                        <p class="pk-help">Not listed? <a class="ul-text-link" href="{{ route('admin.colleges.index') }}">Manage colleges</a></p>
                        @error('college_id')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                        <div data-position-field>
                            <label for="college_position_choice" class="pk-label">Department / Position</label>
                            <select id="college_position_choice" name="college_position_choice" class="pk-input" data-position-choice>
                                <option value="">Choose a position</option>
                                @foreach ($collegePositions as $position)
                                    <option value="{{ $position }}" @selected($collegePositionChoice === $position)>{{ $position }}</option>
                                @endforeach
                                <option value="__other" @selected($collegePositionChoice === '__other')>Other (custom title)</option>
                            </select>
                            <input type="hidden" name="position" id="college_position" data-position-value value="{{ $collegePositionValue }}">
                            <div data-position-custom-wrapper @if ($collegePositionChoice !== '__other') hidden @endif>
                                <label for="college_position_custom" class="pk-label">Custom title</label>
                                <input type="text" id="college_position_custom" data-position-custom maxlength="120" class="pk-input" value="{{ $collegePositionChoice === '__other' ? $collegePositionValue : '' }}" placeholder="Enter a custom title">
                            </div>
                        </div>
                        <p class="pk-help">“College Admin” makes this the one account that manages the college's staff.</p>
                        @error('position')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                        <label for="college_id_display" class="pk-label">College ID</label>
                        <input type="text" id="college_id_display" readonly class="pk-input" value="{{ old('college_id', $editUser?->college_id) }}" placeholder="Filled from the college">
                        </div>
                        <div class="pk-field">
                        <label for="college_name_display" class="pk-label">College name</label>
                        <input type="text" id="college_name_display" readonly class="pk-input" value="{{ old('college_name', $editUser?->college_name) }}" placeholder="Filled from the college">
                        </div>
                    </div>

                    <div id="org-field" class="ucf-unit ucf-fields hidden">
                        <div class="pk-field">
                            <label for="organization_id" class="pk-label">Organization <span class="pk-req">*</span></label>
                            <select name="organization_id" id="organization_id" class="pk-input" required>
                                <option value="">Choose an organization</option>
                                @php
                                    $selectedOrganizationId = old('organization_id', $organizations->first(fn ($organization) => mb_strtolower(trim($organization->name)) === mb_strtolower(trim((string) $editUser?->organization_name)))?->id);
                                @endphp
                                @foreach ($organizations as $organization)
                                    <option value="{{ $organization->id }}" @selected((string) $selectedOrganizationId === (string) $organization->id)>{{ $organization->name }}</option>
                                @endforeach
                                @if ($legacyOrganization)
                                    <option value="legacy" @selected($selectedOrganizationId === 'legacy')>{{ $editUser->organization_name }} (keep existing assignment)</option>
                                @endif
                            </select>
                            <p class="pk-help">Not listed? <a class="ul-text-link" href="{{ route('admin.organizations.index') }}">Manage organizations</a></p>
                            @error('organization_id')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field">
                            <div data-position-field>
                                <label for="org_position_choice" class="pk-label">Position</label>
                                <select id="org_position_choice" name="org_position_choice" class="pk-input" data-position-choice>
                                    <option value="">Choose a position</option>
                                    @foreach ($orgPositions as $position)
                                        <option value="{{ $position }}" @selected($orgPositionChoice === $position)>{{ $position }}</option>
                                    @endforeach
                                    <option value="__other" @selected($orgPositionChoice === '__other')>Other (custom title)</option>
                                </select>
                                <input type="hidden" name="position" id="org_position" data-position-value value="{{ $orgPositionValue }}">
                                <div data-position-custom-wrapper @if ($orgPositionChoice !== '__other') hidden @endif>
                                    <label for="org_position_custom" class="pk-label">Custom title</label>
                                    <input type="text" id="org_position_custom" data-position-custom maxlength="120" class="pk-input" value="{{ $orgPositionChoice === '__other' ? $orgPositionValue : '' }}" placeholder="Enter a custom title">
                                </div>
                            </div>
                            @error('position')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div id="guest-field" class="pk-field ucf-unit hidden">
                        <label for="organization_name_guest" class="pk-label">Organization Name (External)</label>
                        <input type="text" name="organization_name" id="organization_name_guest" class="pk-input" value="{{ old('organization_name', $editUser?->organization_name) }}" placeholder="e.g., ABC Company, XYZ Foundation">
                        <p class="pk-help">Enter the external organization or company name</p>
                    </div>
                </div>
            </div>

            <div class="ucf-actions">
                <a href="{{ route('admin.users.index') }}" class="pk-btn-outline">Cancel</a>
                <button type="submit" class="pk-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0114 0M19 8v6M16 11h6"/></svg>
                    {{ $editing ? 'Save changes' : 'Create User' }}
                </button>
            </div>
        </form>

        <aside class="ucf-aside" aria-label="Account preview">
            <p class="ucf-aside-label">Account preview</p>
            <div class="ucf-id">
                <div class="ucf-id-top">
                    <img src="{{ asset('img/facilities/UA-logo.png') }}" alt="">
                    <div>
                        <strong>University of Antique</strong>
                        <span>Facility Management System</span>
                    </div>
                </div>
                <div class="ucf-id-body">
                    <span class="ucf-id-avatar" id="id-avatar" aria-hidden="true">?</span>
                    <p class="ucf-id-name" id="id-name">New user</p>
                    <p class="ucf-id-email" id="id-email">email@example.com</p>
                    <span class="ucf-id-role is-empty" id="id-role">No role yet</span>
                    <p class="ucf-id-unit" id="id-unit"></p>
                </div>
                <div class="ucf-id-foot">Access card preview</div>
            </div>
        </aside>
    </div>
</div>

<script>
(function () {
    const collegeField = document.getElementById('college-field');
    const orgField = document.getElementById('org-field');
    const guestField = document.getElementById('guest-field');
    const adminField = document.getElementById('admin-field');
    const collegeSelect = document.getElementById('college_id');
    const collegeIdDisplay = document.getElementById('college_id_display');
    const collegeNameDisplay = document.getElementById('college_name_display');
    const collegeNameHidden = document.getElementById('college_name');
    const positionChoices = [...document.querySelectorAll('[data-position-choice]')];
    function syncPositionChoice(choice) {
        const field = choice.closest('[data-position-field]');
        const positionValue = field.querySelector('[data-position-value]');
        const customWrapper = field.querySelector('[data-position-custom-wrapper]');
        const customInput = field.querySelector('[data-position-custom]');
        const isCustom = choice.value === '__other';
        customWrapper.hidden = !isCustom;
        customInput.disabled = choice.disabled || !isCustom;
        customInput.required = isCustom;
        positionValue.value = isCustom ? customInput.value : choice.value;
        positionValue.disabled = choice.disabled;
    }
    positionChoices.forEach(choice => {
        choice.addEventListener('change', () => syncPositionChoice(choice));
        choice.closest('[data-position-field]').querySelector('[data-position-custom]').addEventListener('input', () => syncPositionChoice(choice));
    });
    const syncPositionChoices = () => positionChoices.forEach(syncPositionChoice);
    function syncCollegeFields() {
        if (!collegeSelect) return;
        const selected = collegeSelect.selectedOptions[0];
        const id = collegeSelect.value || '';
        const name = id && selected ? selected.textContent.replace(/ \(disabled.*$/, '').trim() : '';
        collegeIdDisplay.value = id;
        collegeNameDisplay.value = name;
        collegeNameHidden.value = name;
    }
    collegeSelect?.addEventListener('change', syncCollegeFields);
    syncCollegeFields();

    // Same show/hide rules as before, driven by the role cards instead of a select.
    // Hidden unit inputs are disabled so they aren't submitted.
    function syncRoleFields(value) {
        syncVisibility(value);
        adminField.classList.toggle('hidden', value !== 'admin');
        [collegeField, orgField, guestField, adminField].forEach(f => f.querySelectorAll('input, select').forEach(i => { i.disabled = f.classList.contains('hidden'); }));
        syncPositionChoices();
    }

    function syncVisibility(value) {
        if (value === 'college_staff') {
            collegeField.classList.remove('hidden');
            orgField.classList.add('hidden');
            guestField.classList.add('hidden');
        } else if (value === 'org_staff') {
            collegeField.classList.add('hidden');
            orgField.classList.remove('hidden');
            guestField.classList.add('hidden');
        } else if (value === 'guest') {
            collegeField.classList.add('hidden');
            orgField.classList.add('hidden');
            guestField.classList.remove('hidden');
        } else {
            collegeField.classList.add('hidden');
            orgField.classList.add('hidden');
            guestField.classList.add('hidden');
        }
    }

    const form = document.getElementById('user-form');
    const $ = (id) => document.getElementById(id);
    const roleLabels = @json(collect($roles)->map(fn ($r) => $r['label']));
    const checkedRole = () => (form.querySelector('input[name="role"]:checked') || {}).value || '';

    form.querySelectorAll('input[name="role"]').forEach((r) => r.addEventListener('change', () => syncRoleFields(r.value)));

    // Show / hide password
    form.querySelectorAll('.ucf-eye').forEach((btn) => btn.addEventListener('click', () => {
        const input = $(btn.dataset.target);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    }));

    function render() {
        const name = [$('name').value.trim(), $('last_name').value.trim()].filter(Boolean).join(' ');
        $('id-name').textContent = name || 'New user';
        $('id-email').textContent = $('email').value.trim() || 'email@example.com';
        $('id-avatar').textContent = name ? name.split(/\s+/).slice(0, 2).map(w => w[0].toUpperCase()).join('') : '?';
        const role = checkedRole();
        const access = role === 'admin' ? (form.querySelector('input[name="admin_access"]:checked') || {}).value : '';
        const accessLabels = { facility_staff: 'Facilities', maintenance_staff: 'Repair & Maintenance' };
        $('id-role').textContent = accessLabels[access] || roleLabels[role] || 'No role yet';
        $('id-role').classList.toggle('is-empty', !role);
        const unit = role === 'college_staff' ? $('college_id').selectedOptions[0]?.textContent || ''
            : role === 'org_staff' ? $('organization_id').selectedOptions[0]?.textContent || ''
            : role === 'guest' ? $('organization_name_guest').value
            : role === 'admin' ? $('admin_position').value : '';
        $('id-unit').textContent = unit.trim();

        const password = $('password'), confirmation = $('password_confirmation'), match = $('pass-match');
        if (password && confirmation && match) {
            const p = password.value, c = confirmation.value;
            match.textContent = c ? (p === c ? 'Passwords match' : 'Passwords do not match') : '';
            match.className = 'ucf-match' + (c ? (p === c ? ' is-ok' : ' is-bad') : '');
        }
    }
    form.addEventListener('input', render);
    form.addEventListener('change', render);

    syncRoleFields(checkedRole());
    render();
})();
</script>
@endsection
