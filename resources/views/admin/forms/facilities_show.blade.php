@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')
@php
    $p    = $payload ?? [];
    $code = $submission->ticket_code;
    $dailySchedules = $submission->dailyScheduleSummaries();

    $statusMeta = [
        'pending'         => ['Pending review',         'is-warn'],
        'pending_payment' => ['Payment being verified', 'is-warn'],
        'approved'        => ['Approved',               'is-good'],
        'reserved'        => ['Reserved',               'is-final'],
        'disapproved'     => ['Disapproved',            'is-bad'],
        'reservation_denied' => ['Not reserved',         'is-bad'],
        'cancelled'       => ['Cancelled',              'is-neutral'],
    ];
    [$statusLabel, $statusTone] = $statusMeta[$submission->status] ?? [ucfirst(str_replace('_', ' ', (string) $submission->status)), 'is-neutral'];

    $steps = ['Submitted', 'In review', 'Approved', 'Reserved'];
    $step  = match ($submission->status) { 'pending', 'pending_payment' => 2, 'approved' => 3, 'reserved' => 4, default => 0 };

    $parse = function ($d) { try { return $d ? \Carbon\Carbon::parse($d) : null; } catch (\Throwable $e) { return null; } };
    $start = $parse($p['date_activity'] ?? null);
    $end   = $parse($p['date_end'] ?? null);
    $multi = $start && $end && $end->gt($start);
    $days  = $multi ? $start->diffInDays($end) + 1 : 1;

    $tr    = $p['time_range'] ?? [];
    $clock = function ($t) { try { return $t ? \Carbon\Carbon::createFromFormat('H:i', substr($t, 0, 5)) : null; } catch (\Throwable $e) { return null; } };
    $tFrom = $clock($tr['start'] ?? null);
    $tTo   = $clock($tr['end'] ?? null);
    $timeLabel = $dailySchedules ? 'Varies by day' : ($tFrom ? $tFrom->format('g:i A') . ($tTo ? ' – ' . $tTo->format('g:i A') : '') : '—');

    $venueTitle = $facilities->isNotEmpty() ? $facilities->pluck('name')->join(', ') : ($p['facility_name'] ?? 'Facility request');

    $equipment = $dailySchedules ? collect() : \App\Models\FormSubmission::equipmentItems($p);

    $isGuest       = $submission->requester_type === 'guest';
    $requesterName = ($submission->payload['client_name'] ?? null) ?: (optional($submission->requester)->name ?? 'Unknown');

    $canDecide  = $submission->status === 'pending' || ($submission->status === 'pending_payment' && $submission->payment_status === 'payment_verified');
    $canPdf     = in_array($submission->status, ['approved', 'reserved'], true);
    $canReserve = $submission->status === 'approved'
        && ($submission->requester_type !== 'guest' || $submission->payment_status === 'payment_verified');

    // Back: return to wherever the admin came from (list, bookings…), else the requests list
    $previous = url()->previous();
    $backUrl  = ($previous && $previous !== url()->current() && str_starts_with($previous, url('/')))
        ? $previous
        : route('admin.forms.facilities.index');
@endphp

<div class="pk-page rqd">
    <a href="{{ $backUrl }}" class="rqd-return">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
        Back to requests
    </a>

    {{-- Banner --}}
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/paghiusa-hall.jpg') }}')">
        <div class="u-minw-0">
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7a2 2 0 012-2h12a2 2 0 012 2v3a2 2 0 000 4v3a2 2 0 01-2 2H6a2 2 0 01-2-2v-3a2 2 0 000-4z"/><path d="M13 5v2M13 11v2M13 17v2"/></svg>
                Request #{{ $submission->id }} · <span class="rqd-code">{{ $code }}</span>
            </p>
            <h1>{{ $venueTitle }}</h1>
            <p class="pk-hero-sub">
                {{ $start ? ($multi ? $start->format('D, M j') . ' → ' . $end->format('D, M j, Y') : $start->format('l, F j, Y')) : 'Date not set' }}
                · {{ $timeLabel }}
            </p>
            <div class="rqd-meta">
                <span class="rqd-status {{ $statusTone }}">{{ $statusLabel }}</span>
                <span class="rqd-meta-item">Submitted {{ $submission->created_at?->format('M j, Y · g:i A') ?? '—' }}</span>
            </div>
        </div>
        <div class="pk-hero-actions">
            @if ($canPdf)
                <a href="{{ $isGuest ? route('admin.forms.facilities.guest-pdf', $submission) : route('admin.forms.facilities.pdf', $submission) }}" target="_blank" rel="noopener" class="pk-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                    View PDF
                </a>
            @endif
            <a href="{{ $backUrl }}" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                Back
            </a>
        </div>
    </section>

    @if (session('status'))
        <div class="pk-flash u-m-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="pk-flash rqd-flash-bad u-m-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Progress --}}
    <section class="rqd-card rqd-progress" aria-label="Request progress">
        @if ($step > 0)
            <ol class="rqd-steps">
                @foreach ($steps as $i => $label)
                    @php
                        $current = $step === 2 && $i === 1;
                        $done    = !$current && $i + 1 <= $step;
                    @endphp
                    <li class="rqd-step {{ $done ? 'is-done' : '' }} {{ $current ? 'is-current' : '' }}">
                        <span class="rqd-dot" aria-hidden="true">
                            @if ($done)<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>@else{{ $i + 1 }}@endif
                        </span>
                        <span class="rqd-step-label">{{ $label }}</span>
                        <span class="rqd-step-sub">
                            @if ($i === 0){{ $submission->created_at?->format('M j') }}
                            @elseif ($current){{ $submission->status === 'pending_payment' ? 'Checking payment' : 'Needs your decision' }}
                            @elseif ($done)Done
                            @else Next @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        @else
            <div class="rqd-stopped {{ $statusTone }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
                <div>
                    <strong>Request {{ strtolower($statusLabel) }}</strong>
                    <span>{{ $submission->status === 'cancelled' ? 'The requester cancelled this request.' : ($submission->status === 'reservation_denied' ? 'This request was approved but could not be reserved.' : 'This request was not approved.') }}</span>
                </div>
            </div>
        @endif
    </section>

    <div class="rqd-grid">
        <div class="rqd-side">
            {{-- Event details --}}
            <section class="rqd-card">
                <h2 class="rqd-card-title">Event details</h2>

                <div class="rqd-when">
                    <div class="rqd-dates">
                        @if ($start)
                            <div class="rqd-date">
                                <span class="rqd-date-m">{{ $start->format('M') }}</span>
                                <span class="rqd-date-d">{{ $start->format('j') }}</span>
                                <span class="rqd-date-w">{{ $start->format('D') }}</span>
                            </div>
                            @if ($multi)
                                <span class="rqd-date-arrow" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                                <div class="rqd-date">
                                    <span class="rqd-date-m">{{ $end->format('M') }}</span>
                                    <span class="rqd-date-d">{{ $end->format('j') }}</span>
                                    <span class="rqd-date-w">{{ $end->format('D') }}</span>
                                </div>
                            @endif
                        @else
                            <p class="rqd-muted">Date not set</p>
                        @endif

                    </div>
                    <div class="rqd-when-text">
                        <p class="rqd-time">{{ $timeLabel }}</p>
                        <p class="rqd-muted">{{ $multi ? $days . ' days · ' . ($dailySchedules ? 'schedule varies by day' : 'same time each day') : ($start ? $start->format('Y') : '') }}</p>
                    </div>
                </div>

                <dl class="rqd-rows">
                    <div class="rqd-row">
                        <dt>Venue</dt>
                        <dd>
                            @if ($facilities->isNotEmpty())
                                {{ $facilities->map(fn ($venue) => $venue->name . ($venue->location ? ' · ' . $venue->location : ''))->join(', ') }}
                            @else
                                Unknown <span class="rqd-sub">ID: {{ $p['facility_id'] ?? 'N/A' }}</span>
                            @endif
                        </dd>
                    </div>
                    @if ($dailySchedules)
                        <div class="rqd-row">
                            <dt>Schedule by day</dt>
                            <dd>
                                <ul class="rqd-daily-schedules">
                                    @foreach ($dailySchedules as $schedule)
                                        <li><strong>{{ $schedule['date'] }}</strong> · {{ $schedule['time'] }} · {{ implode(', ', $schedule['venues']) ?: 'No venue' }}</li>
                                    @endforeach
                                </ul>
                            </dd>
                        </div>
                    @endif
                    <div class="rqd-row">
                        <dt>Purpose</dt>
                        <dd>{{ $p['purpose'] ?? '—' }}</dd>
                    </div>
                    @if (!empty($p['number_of_persons']))
                    <div class="rqd-row">
                        <dt>Number of persons</dt>
                        <dd>{{ number_format($p['number_of_persons']) }}</dd>
                    </div>
                    @endif
                    <div class="rqd-row">
                        <dt>Date requested</dt>
                        <dd>{{ $p['date_request'] ?? '—' }}</dd>
                    </div>
                    @if (!empty($p['control_no']))
                        <div class="rqd-row">
                            <dt>Control no.</dt>
                            <dd class="rqd-mono">{{ $p['control_no'] }}</dd>
                        </div>
                    @endif
                </dl>
            </section>

            {{-- Requester & signatories --}}
            <section class="rqd-card">
                <h2 class="rqd-card-title">Requester &amp; signatories</h2>
                <dl class="rqd-rows">
                    <div class="rqd-row">
                        <dt>Requester</dt>
                        <dd>
                            {{ $requesterName }}
                            <span class="rqd-sub">{{ $submission->requester_type }} · {{ $submission->requester_unit ?? 'N/A' }}</span>
                        </dd>
                    </div>
                    @if (!empty($submission->payload['contact_number']) || !empty($submission->payload['email']) || !empty($submission->payload['address']))
                        <div class="rqd-row">
                            <dt>Guest contact</dt>
                            <dd>
                                {{ $submission->payload['contact_number'] ?? '—' }}
                                @if (!empty($submission->payload['email']))<a href="mailto:{{ $submission->payload['email'] }}" class="rqd-link">{{ $submission->payload['email'] }}</a>@endif
                                @if (!empty($submission->payload['street_address']))
                                    <span class="rqd-sub">{{ $submission->payload['street_address'] }}</span>
                                    <span class="rqd-sub">{{ collect([$submission->payload['barangay'] ?? null, $submission->payload['city_municipality'] ?? null, $submission->payload['province'] ?? null, $submission->payload['country'] ?? null])->filter()->join(', ') }}</span>
                                @elseif (!empty($submission->payload['address']))
                                    <span class="rqd-sub">{{ $submission->payload['address'] }}</span>
                                @endif
                            </dd>
                        </div>
                    @endif
                    <div class="rqd-row">
                        <dt>Noted by</dt>
                        <dd>
                            {{ ($p['noted_signatory_name'] ?? null) ? $p['noted_signatory_name'] . (!empty($p['noted_signatory_position']) ? ' · ' . $p['noted_signatory_position'] : '') : 'Not set' }}
                            @if (!empty($p['noted_datetime']))<span class="rqd-sub">{{ $p['noted_datetime'] }}</span>@endif
                        </dd>
                    </div>
                    <div class="rqd-row">
                        <dt>Head of Office (GSU)</dt>
                        <dd>
                            {{ $p['approved_head_name'] ?? 'Not set' }}
                            @if (!empty($p['approved_datetime']))<span class="rqd-sub">{{ $p['approved_datetime'] }}</span>@endif
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <div class="rqd-side">
            {{-- Decision / documents --}}
            <section class="rqd-card rqd-actions">
                <h2 class="rqd-card-title">{{ $canDecide ? 'Decision' : 'Documents' }}</h2>

                @if ($submission->status === 'pending_payment' && ! $canDecide)
                    <p class="rqd-note is-warn">Payment has been uploaded. Verify it below before approving.</p>
                @endif

                @if ($isGuest && $canDecide && $quote)
                    <section class="rqd-pricing" aria-labelledby="guest-pricing-title">
                        <div>
                            <h3 id="guest-pricing-title">Guest pricing review</h3>
                            <p class="rqd-muted">Review or adjust each venue rate. Save changes to update the total, then preview the filled form before approving. Approval uses the last saved rates.</p>
                        </div>
                        <form method="POST" action="{{ route('admin.forms.facilities.guest-pricing', $submission) }}" class="rqd-price-form">
                            @csrf
                            <div class="rqd-price-table-wrap">
                                <table class="rqd-price-table">
                                    <thead>
                                        <tr><th>Venue</th><th>Rate</th><th>Days</th><th>Line total</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($quote['rows'] as $row)
                                            <tr>
                                                <th scope="row">
                                                    {{ $row['name'] }}
                                                    <small>{{ \App\Support\VenueRates::isPerHead($row['name']) ? 'per person / day' : 'per venue / day' }}</small>
                                                </th>
                                                <td>
                                                    <input id="venue-rate-{{ $row['facility_id'] }}" type="number" name="venue_rates[{{ $row['facility_id'] }}]" aria-label="{{ $row['name'] }} rate" min="0" max="999999999.99" step="0.01" required value="{{ old('venue_rates.' . $row['facility_id'], $row['rate'] === null ? '' : number_format($row['rate'], 2, '.', '')) }}">
                                                </td>
                                                <td>{{ $row['days'] }}</td>
                                                <td>{{ $row['total'] === null ? 'Set rate' : '₱ ' . number_format($row['total'], 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3">Total</th>
                                            <td>{{ $quote['complete'] ? '₱ ' . number_format($quote['total'], 2) : 'Complete rates above' }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <button type="submit" class="rqd-btn is-good">Save venue rates</button>
                        </form>
                        <a href="{{ route('admin.forms.facilities.guest-pdf', $submission) }}" target="_blank" rel="noopener" class="rqd-doc">
                            <span class="rqd-doc-icon" aria-hidden="true">PDF</span>
                            <span class="u-minw-0">
                                <strong>Preview guest form</strong>
                                <span>Review the form and pricing sent to the guest</span>
                            </span>
                        </a>
                    </section>
                @endif

                @if ($canDecide)
                    <p class="rqd-muted">{{ $isGuest ? 'Approval sends the guest their cashier form and unlocks receipt upload. Approval does not reserve the venue.' : 'Approve to confirm the venue, or disapprove to decline this request.' }}</p>
                    <div class="rqd-btn-row">
                        <form method="POST" action="{{ route('admin.forms.facilities.approve', $submission) }}" data-confirm="Approve this facility request?" data-confirm-title="Approve request?" data-confirm-action="Approve request">
                            @csrf
                            @if ($isGuest)
                                <label class="rqd-price-confirm">
                                    <input type="checkbox" name="pricing_confirmed" value="1" required>
                                    I confirm the guest pricing is correct{{ $quote['complete'] ? ' (₱ ' . number_format($quote['total'], 2) . ')' : '' }}.
                                </label>
                            @endif
                            <button type="submit" class="rqd-btn is-good" @if ($isGuest && !$quote['complete']) disabled @endif>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
                                Approve
                            </button>
                        </form>
                        <form class="rqd-disapprove-form" method="POST" action="{{ route('admin.forms.facilities.disapprove', $submission) }}" data-confirm="Disapprove this facility request? The reason will be sent to the requester." data-confirm-title="Disapprove request?" data-confirm-action="Disapprove request" data-confirm-tone="danger">
                            @csrf
                            <label class="rqd-muted" for="disapproval-reason">Reason for disapproval (required)</label>
                            <textarea class="pk-input" id="disapproval-reason" name="reason" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea>
                            <button type="submit" class="rqd-btn is-bad">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                                Disapprove
                            </button>
                        </form>
                    </div>
                @endif

                @if ($submission->status === 'approved')
                    <p class="rqd-note is-good">This request has been approved.</p>
                    @if ($submission->requester_type === 'guest')
                        @if ($submission->payment_status === 'payment_uploaded')
                            <p class="rqd-note is-warn">The guest uploaded a receipt. Verify the payment below before reserving.</p>
                        @elseif ($submission->payment_status === 'payment_verified')
                            <p class="rqd-note is-good">Payment verified. The request is ready for the reservation decision.</p>
                        @else
                            <p class="rqd-note is-warn">Not reserved yet. The guest must upload cashier payment details through the request tracker.</p>
                        @endif
                        @if ($canReserve)
                            <form method="POST" action="{{ route('admin.forms.facilities.set-reservation', $submission) }}" class="rqd-disapprove-form" data-confirm="Reserve this approved request?" data-confirm-title="Confirm reservation" data-confirm-action="Reserve request">
                                @csrf
                                <label class="rqd-muted" for="reservation-notes">Note to guest (optional)</label>
                                <textarea class="pk-input" id="reservation-notes" name="notes" rows="3" maxlength="1000">{{ old('notes') }}</textarea>
                                <button type="submit" class="rqd-btn is-good">
                                    Reserve request
                                </button>
                            </form>
                        @endif
                        @if (in_array($submission->payment_status, ['payment_uploaded', 'payment_verified'], true))
                            <form method="POST" action="{{ route('admin.forms.facilities.deny-reservation', $submission) }}" class="rqd-disapprove-form" data-confirm="Decline to reserve this request? The reason will be emailed to the guest." data-confirm-title="Decline reservation?" data-confirm-action="Decline reservation" data-confirm-tone="danger">
                                @csrf
                                <label class="rqd-muted" for="reservation-denial-reason">Reason for not reserving (required)</label>
                                <textarea class="pk-input" id="reservation-denial-reason" name="reason" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea>
                                <button type="submit" class="rqd-btn is-bad">Do not reserve</button>
                            </form>
                        @endif
                    @endif
                @elseif ($submission->status === 'reserved')
                    <p class="rqd-note is-info">This request is reserved on the calendar.</p>
                @endif

                @if ($canPdf)
                    <a href="{{ $isGuest ? route('admin.forms.facilities.guest-pdf', $submission) : route('admin.forms.facilities.pdf', $submission) }}" target="_blank" rel="noopener" class="rqd-doc">
                        <span class="rqd-doc-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/></svg>
                        </span>
                        <span class="u-minw-0">
                            <strong>Facilities &amp; Utilization Form</strong>
                            <span>Opens the filled-in PDF in a new tab</span>
                        </span>
                        <svg class="rqd-doc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7M8 7h9v9"/></svg>
                    </a>
                @elseif (! $canDecide)
                    <p class="rqd-muted">The PDF form is available once the request is approved.</p>
                @endif
            </section>

            @if ($submission->status === 'disapproved' && !empty($p['disapproval_reason']))
                <section class="rqd-card">
                    <h2 class="rqd-card-title">Disapproval reason</h2>
                    <p>{{ $p['disapproval_reason'] }}</p>
                </section>
            @elseif ($submission->status === 'reservation_denied' && !empty($p['reservation_denial_reason']))
                <section class="rqd-card">
                    <h2 class="rqd-card-title">Reason not reserved</h2>
                    <p>{{ $p['reservation_denial_reason'] }}</p>
                </section>
            @elseif ($submission->status === 'reserved' && !empty($p['reservation_notes']))
                <section class="rqd-card">
                    <h2 class="rqd-card-title">Note sent to guest</h2>
                    <p>{{ $p['reservation_notes'] }}</p>
                </section>
            @endif

            {{-- Equipment --}}
            <section class="rqd-card">
                <div class="rqd-card-head">
                    <h2 class="rqd-card-title">Equipment</h2>
                    <span class="rqd-count">{{ $dailySchedules ? count($dailySchedules) . ' days' : $equipment->sum('qty') . ' ' . \Illuminate\Support\Str::plural('item', $equipment->sum('qty')) }}</span>
                </div>
                @if ($dailySchedules)
                    <ul class="rqd-equip">
                        @foreach ($dailySchedules as $schedule)
                            <li>
                                <span>{{ $schedule['date'] }} · {{ implode(', ', $schedule['equipment']) ?: 'No equipment requested' }}</span>
                                <strong>{{ $schedule['time'] }}</strong>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($equipment->isNotEmpty())
                    <ul class="rqd-equip">
                        @foreach ($equipment as $item)
                            <li><span>{{ $item['label'] }}</span><strong>× {{ $item['qty'] }}</strong></li>
                        @endforeach
                    </ul>
                @else
                    <p class="rqd-muted">No equipment requested.</p>
                @endif
                @if (!empty($p['equipment_other']))
                    <p class="rqd-sub"><strong>Other:</strong> {{ $p['equipment_other'] }}</p>
                @endif
            </section>

            {{-- Payment --}}
            @if ($submission->payment_attachment || ($submission->requester_type === 'guest' && in_array($submission->payment_status, ['pending_payment', 'payment_uploaded', 'payment_verified'], true)))
                <section class="rqd-card">
                    <h2 class="rqd-card-title">Payment</h2>
                    <dl class="rqd-rows">
                        <div class="rqd-row">
                            <dt>Status</dt>
                            <dd>
                                @if ($submission->payment_status === 'pending_payment')
                                    <span class="pk-pill is-warn">Awaiting guest receipt</span>
                                @elseif ($submission->payment_status === 'payment_uploaded')
                                    <span class="pk-pill is-warn">Awaiting verification</span>
                                @elseif ($submission->payment_status === 'payment_verified')
                                    <span class="pk-pill is-good">Verified</span>
                                @else
                                    <span class="pk-pill is-neutral">{{ ucfirst(str_replace('_', ' ', $submission->payment_status)) }}</span>
                                @endif
                            </dd>
                        </div>
                        @if ($submission->payment_attachment)
                            <div class="rqd-row">
                                <dt>Receipt</dt>
                                <dd><a href="{{ route('payment-receipts.show', $submission) }}" target="_blank" rel="noopener" class="rqd-link">View receipt</a></dd>
                            </div>
                        @else
                            <div class="rqd-row">
                                <dt>Receipt</dt>
                                <dd>Guest can upload a cashier receipt using the request tracker.</dd>
                            </div>
                        @endif
                        @if ($submission->payment_method || $submission->payment_reference || $submission->payment_amount !== null)
                            <div class="rqd-row">
                                <dt>Payment details</dt>
                                <dd>
                                    {{ $submission->payment_method ? ucfirst(str_replace('_', ' ', $submission->payment_method)) : 'Method not provided' }}
                                    @if ($submission->payment_reference) · Ref {{ $submission->payment_reference }} @endif
                                    @if ($submission->payment_amount !== null) · ₱{{ number_format((float) $submission->payment_amount, 2) }} @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                    @if ($submission->payment_status === 'payment_uploaded')
                        <form method="POST" action="{{ route('admin.forms.facilities.verify-payment', $submission) }}" class="rqd-btn-row rqd-payment-form">
                            @csrf
                            <button type="submit" class="rqd-btn is-good">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
                                Verify payment
                            </button>
                        </form>
                    @endif
                </section>
            @endif

            @if (!empty($payload['attachments']))
                <section class="rqd-card">
                    <h2 class="rqd-card-title">Supporting documents</h2>
                    <ul class="rqd-equip">
                        @foreach ($payload['attachments'] as $index => $attachment)
                            <li>
                                <span>Attachment {{ $index + 1 }} ({{ strtoupper(pathinfo($attachment, PATHINFO_EXTENSION)) }})</span>
                                <a href="{{ route('payment-attachments.show', [$submission, $index]) }}" class="rqd-link">Download</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
