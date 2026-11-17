@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')
{{-- Same layout as the College/Org ticket detail (layouts/partials/ticket-detail.blade.php), plus the admin update form. --}}
@php
    $statusMeta = [
        'notified' => ['Notified', 'is-neutral'],
        'pending'  => ['Pending',  'is-warn'],
        'ongoing'  => ['Ongoing',  'is-info'],
        'success'  => ['Success',  'is-good'],
        'replacement' => ['Replacement', 'is-bad'],
    ];
    [$statusLabel, $statusTone] = $statusMeta[$ticket->status] ?? [ucfirst(str_replace('_', ' ', (string) $ticket->status)), 'is-neutral'];
    $sentAt       = $ticket->requested_at ?? $ticket->created_at;
    $facilityName = $ticket->facility?->name ?? $ticket->facility_other ?? 'Facility removed';
    $sender       = $ticket->requester?->name ?? 'Unknown';
    $initials     = collect(preg_split('/\s+/', trim((string) $sender)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
@endphp

<div class="pk-page rqd">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/new-avr.jpg') }}')">
        <div class="u-minw-0">
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/></svg>
                Repair &amp; maintenance · <span class="rqd-code">{{ $ticket->ticket_code }}</span>
            </p>
            <h1>{{ $ticket->subject }}</h1>
            <p class="pk-hero-sub">{{ $facilityName }}</p>
            <div class="rqd-meta">
                <span class="rqd-status {{ $statusTone }}">{{ $statusLabel }}</span>
                <span class="rqd-meta-item">Sent {{ $sentAt?->format('M j, Y · g:i A') ?? '—' }}</span>
            </div>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('admin.maintenance-tickets.index') }}" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                All tickets
            </a>
        </div>
    </section>

    @if (session('status'))
        <div class="pk-flash" role="status">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
            {{ session('status') }}
        </div>
    @endif

    <div class="rqd-grid">
        <div class="rqd-side">
            {{-- Issue details --}}
            <section class="rqd-card">
                <h2 class="rqd-card-title">Issue details</h2>
                <dl class="rqd-rows">
                    <div class="rqd-row">
                        <dt>Facility</dt>
                        <dd>{{ $facilityName }}</dd>
                    </div>
                    <div class="rqd-row">
                        <dt>Subject</dt>
                        <dd>{{ $ticket->subject }}</dd>
                    </div>
                    <div class="rqd-row">
                        <dt>Message</dt>
                        <dd class="rqd-pre">{{ $ticket->issue_description }}</dd>
                    </div>
                    <div class="rqd-row">
                        <dt>Sent</dt>
                        <dd>{{ $sentAt?->format('M j, Y · g:i A') ?? '—' }}</dd>
                    </div>
                    @if ($ticket->completed_at)
                        <div class="rqd-row">
                            <dt>Completed</dt>
                            <dd>{{ $ticket->completed_at->format('M j, Y · g:i A') }}</dd>
                        </div>
                    @endif
                    <div class="rqd-row">
                        <dt>Tracking code</dt>
                        <dd class="rqd-mono">{{ $ticket->ticket_code }}</dd>
                    </div>
                </dl>
            </section>

            {{-- Sender --}}
            <section class="rqd-card">
                <h2 class="rqd-card-title">Sender</h2>
                <div class="mtd-sender">
                    <span class="pk-avatar" aria-hidden="true">{{ $initials }}</span>
                    <div class="u-minw-0">
                        <p class="mtd-sender-name">{{ $sender }}</p>
                        @if ($ticket->requester?->email)
                            <p class="mtd-sender-email">{{ $ticket->requester->email }}</p>
                        @endif
                    </div>
                </div>
                <dl class="rqd-rows">
                    <div class="rqd-row">
                        <dt>College</dt>
                        <dd>{{ $ticket->requester?->college_name ?? 'Not specified' }}</dd>
                    </div>
                </dl>
            </section>

            {{-- Conversation with the college staff who sent the ticket --}}
            @if ($ticket->requester?->isCollegeStaff())
                @include('layouts.partials.ticket-conversation', [
                    'ticket'    => $ticket,
                    'fetchUrl'  => route('admin.maintenance-tickets.messages', $ticket),
                    'sendUrl'   => route('admin.maintenance-tickets.messages.store', $ticket),
                    'otherSide' => $sender . ($ticket->requester->college_name ? ' (' . $ticket->requester->college_name . ')' : ''),
                ])
            @endif
        </div>

        {{-- Update form --}}
        <section class="rqd-card mtd-form-card">
            <h2 class="rqd-card-title">Update ticket</h2>
            <p class="rqd-muted">The sender is notified when the status changes.</p>

            <form method="POST" action="{{ route('admin.maintenance-tickets.update', $ticket) }}" class="mtd-form">
                @csrf
                @method('PUT')

                @if ($errors->any())
                    <div class="pk-errors" role="alert">
                        <strong>Please fix the following:</strong>
                        <ul>
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <div class="pk-field">
                    <label for="status" class="pk-label">Current status <span class="pk-req">*</span></label>
                    <select id="status" name="status" required class="pk-input">
                        <option value="notified" disabled @selected($ticket->status === 'notified')>Notified</option>
                        @foreach (['pending' => 'Pending', 'ongoing' => 'Ongoing', 'success' => 'Success', 'replacement' => 'Replacement'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $ticket->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @php $isReplacement = old('status', $ticket->status) === 'replacement'; @endphp
                <div class="pk-field">
                    <label for="admin_remarks" class="pk-label">
                        <span data-remarks-label>{{ $isReplacement ? 'Reason for replacement' : 'Update for sender' }}</span>
                        <span class="pk-req" data-remarks-req @if (! $isReplacement) hidden @endif>*</span>
                    </label>
                    <textarea id="admin_remarks" name="admin_remarks" rows="5" maxlength="5000" class="pk-input" @required($isReplacement)
                        placeholder="{{ $isReplacement ? 'e.g. The compressor is burnt out and the unit is past repair; a new aircon unit is needed.' : 'e.g. Technician scheduled for Monday morning.' }}">{{ old('admin_remarks', $ticket->admin_remarks) }}</textarea>
                    <p class="pk-help" data-remarks-help>{{ $isReplacement ? 'Required. Explain why it can\'t be repaired and what needs to be replaced. Shown to the sender.' : 'Shown to the sender on their request page.' }}</p>
                </div>

                <fieldset class="mtd-failure-fields">
                    <legend class="pk-label">Failure report <span class="u-optional">(required when status is Replacement)</span></legend>
                    <div class="pk-field">
                        <label for="failure_reason" class="pk-label">Why could it not be fixed?</label>
                        <textarea id="failure_reason" name="failure_reason" rows="3" maxlength="5000" class="pk-input" @required($isReplacement)>{{ old('failure_reason', $ticket->failure_reason) }}</textarea>
                    </div>
                    <div class="pk-field">
                        <label for="resolution_action" class="pk-label">Action taken / feedback</label>
                        <textarea id="resolution_action" name="resolution_action" rows="3" maxlength="5000" class="pk-input" @required($isReplacement)>{{ old('resolution_action', $ticket->resolution_action) }}</textarea>
                    </div>
                    <div class="pk-field">
                        <label for="replacement_recommendation" class="pk-label">Replacement recommendation</label>
                        <textarea id="replacement_recommendation" name="replacement_recommendation" rows="2" maxlength="5000" class="pk-input" placeholder="e.g. Replace with an industrial fan">{{ old('replacement_recommendation', $ticket->replacement_recommendation) }}</textarea>
                    </div>
                </fieldset>

                <div class="pk-form-actions">
                    <a href="{{ route('admin.maintenance-tickets.index') }}" class="pk-btn-outline">Cancel</a>
                    <button type="submit" class="pk-btn">Save update</button>
                </div>
            </form>
        </section>
    </div>
</div>

<style>
    .mtd-sender { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
    .mtd-sender .pk-avatar { width: 40px; height: 40px; font-size: 13px; flex-shrink: 0; }
    .mtd-sender-name { margin: 0; font-size: 15px; font-weight: 600; color: #0f172a; }
    .mtd-sender-email { margin: 2px 0 0; font-size: 13px; color: #64748B; overflow-wrap: anywhere; }
    .mtd-form-card .rqd-muted { margin: 0 0 18px; }
    .mtd-form { display: flex; flex-direction: column; gap: 16px; }
    .mtd-form .pk-errors { margin-bottom: 0; }
    .mtd-form textarea.pk-input { resize: vertical; min-height: 120px; }
    .mtd-form .pk-form-actions { padding-top: 16px; }
</style>

<script>
    // Replacement needs a reason: swap the remarks label/help and make it required
    (function () {
        const status = document.getElementById('status');
        const box = document.getElementById('admin_remarks');
        if (!status || !box) return;
        const failureReason = document.getElementById('failure_reason');
        const resolutionAction = document.getElementById('resolution_action');
        const label = document.querySelector('[data-remarks-label]');
        const req = document.querySelector('[data-remarks-req]');
        const help = document.querySelector('[data-remarks-help]');
        status.addEventListener('change', function () {
            const on = status.value === 'replacement';
            box.required = on;
            if (failureReason) failureReason.required = on;
            if (resolutionAction) resolutionAction.required = on;
            req.hidden = !on;
            label.textContent = on ? 'Reason for replacement' : 'Update for sender';
            box.placeholder = on ? 'e.g. The compressor is burnt out and the unit is past repair; a new aircon unit is needed.' : 'e.g. Technician scheduled for Monday morning.';
            help.textContent = on ? 'Required. Explain why it can\'t be repaired and what needs to be replaced. Shown to the sender.' : 'Shown to the sender on their request page.';
        });
    })();
</script>
@endsection
