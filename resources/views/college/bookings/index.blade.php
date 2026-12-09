@extends('layouts.college')

@section('college-content')
@include('layouts.partials.page-kit')
@php
    $statusTabs = ['' => 'All', 'reserved' => 'Reserved', 'rescheduled' => 'Rescheduled'];
    $currentStatus = (string) request('status', '');
    $hasFilters = request()->filled('search') || request()->filled('facility_id') || request()->filled('month') || $currentStatus !== '';
    $displayBookings = $bookings->getCollection()
        ->groupBy(function ($booking) {
            $submissionId = $booking->additional_details['form_submission_id'] ?? null;
            if ($submissionId) {
                return 'submission-' . $submissionId;
            }

            $baseCode = preg_replace('/-D\d+$/', '', (string) $booking->booking_code);
            return $baseCode !== '' ? 'code-' . $baseCode : 'booking-' . $booking->id;
        })
        ->map(function ($days) {
            $days = $days->sortBy('start_time')->values();
            return $days->first()->setRelation('days', $days);
        })
        ->sortByDesc('start_time')
        ->values();
    $byMonth = $displayBookings->groupBy(fn ($b) => $b->start_time->format('F Y'));
    $now = now();
@endphp

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 012-2h10a2 2 0 012 2z"/></svg>
                Reservations
            </p>
            <h1>My Reservations</h1>
            <p class="pk-hero-sub">Your reserved and rescheduled bookings, newest first.</p>
        </div>
        <div class="pk-hero-actions">
            <div class="pk-stat is-dark pk-stat--glass pk-stat--hero u-minw-150">
                <div>
                    <p class="pk-stat-label u-mb-6">{{ $hasFilters ? 'Matching days' : 'Active days' }}</p>
                    <p class="pk-stat-value">{{ $bookings->total() }}</p>
                </div>
            </div>
        </div>
    </section>

    <nav class="crsv-tabs" aria-label="Filter by status">
        @foreach ($statusTabs as $value => $label)
            @php $params = array_filter(array_merge(request()->except(['status', 'page']), ['status' => $value]), fn ($v) => $v !== '' && $v !== null); @endphp
            <a href="{{ route('college.bookings.index', $params) }}"
               class="crsv-tab {{ $currentStatus === $value ? 'is-active' : '' }}"
               @if ($currentStatus === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <!-- Filter Form -->
    <form method="GET" action="{{ route('college.bookings.index') }}" class="crsv-filter" data-mobile-filters>
        @if ($currentStatus !== '')
            <input type="hidden" name="status" value="{{ $currentStatus }}">
        @endif
        <div class="pk-field">
            <label for="search" class="pk-label">Search</label>
            <div class="crsv-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                <input type="text" id="search" name="search" class="pk-input" placeholder="Facility or purpose..." value="{{ request('search') }}" />
            </div>
        </div>
        <div class="pk-field">
            <label for="facility_id" class="pk-label">Facility</label>
            <select id="facility_id" name="facility_id" class="pk-input">
                <option value="">All Facilities</option>
                @foreach ($facilities as $facility)
                    <option value="{{ $facility->id }}" {{ request('facility_id') == $facility->id ? 'selected' : '' }}>{{ $facility->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="pk-field">
            <label for="month" class="pk-label">Month</label>
            <input type="month" id="month" name="month" class="pk-input" value="{{ request('month') }}" />
        </div>
        <div class="crsv-filter-actions">
            <button type="submit" class="pk-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4 2v-8z"/></svg>
                Filter
            </button>
            <a href="{{ route('college.bookings.index') }}" class="pk-btn-outline">Clear</a>
        </div>
    </form>

    @if ($displayBookings->isNotEmpty())
        @foreach ($byMonth as $month => $items)
            <section class="crsv-month" aria-label="{{ $month }}">
                <h2 class="crsv-month-title">{{ $month }}</h2>
                <div class="crsv-list">
                    @foreach ($items as $booking)
                        @php
                            $days = $booking->days ?? collect([$booking]);
                            $lastDay = $days->last();
                            $dayCount = $days->count();
                            $statuses = $days->pluck('status')->unique()->values();
                            $allVenues = $days->flatMap(fn ($day) => $day->facilities)->unique('id')->values();
                            $past = $days->every(fn ($day) => $day->end_time && $day->end_time->lt($now));
                            $ongoing = $days->contains(fn ($day) => $day->start_time->lte($now) && $day->end_time && $day->end_time->gte($now));
                            $nextDay = $days->first(fn ($day) => $day->start_time->gt($now)) ?? $booking;
                            $toneFor = fn ($s) => $s === 'rescheduled' ? 'is-warn' : 'is-info';
                        @endphp
                        <article class="crsv-item {{ $past ? 'is-past' : '' }}">
                            <span class="crsv-date" aria-hidden="true">
                                <span class="crsv-date-dow">{{ $booking->start_time->format('D') }}</span>
                                <span class="crsv-date-day">{{ $booking->start_time->format('d') }}</span>
                            </span>
                            <div class="u-minw-0">
                                <p class="crsv-time">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                    @if ($dayCount > 1)
                                        {{ $booking->start_time->format($booking->start_time->year === $lastDay->start_time->year ? 'M j' : 'M j, Y') }} – {{ $lastDay->start_time->format('M j, Y') }} · {{ $dayCount }} days
                                    @else
                                        {{ $booking->start_time->format('M j, Y') }} · {{ $booking->start_time->format('g:i A') }} – {{ $booking->end_time->format('g:i A') }}
                                    @endif
                                </p>
                                <p class="crsv-purpose">{{ Str::limit($booking->purpose ?? '-', 80) }}</p>
                                @if ($dayCount > 1)
                                    <details class="crsv-day-details">
                                        <summary>View schedule for each day</summary>
                                        <ul>
                                            @foreach ($days as $dayBooking)
                                                <li>
                                                    <strong>{{ $dayBooking->start_time->format('D, M j, Y') }}</strong>
                                                    <span>{{ $dayBooking->start_time->format('g:i A') }} – {{ $dayBooking->end_time->format('g:i A') }} · {{ $dayBooking->facilities->pluck('name')->join(', ') ?: 'Unknown' }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                                <div class="crsv-venues">
                                    @forelse ($allVenues as $venue)
                                        <span class="crsv-venue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14"/></svg>{{ $venue->name }}</span>
                                    @empty
                                        <span class="crsv-venue">Unknown</span>
                                    @endforelse
                                </div>
                            </div>
                            <div class="crsv-side">
                                @foreach ($statuses as $status)
                                    <span class="pk-pill {{ $toneFor($status) }}">{{ ucfirst($status) }}@if ($statuses->count() > 1) ({{ $days->where('status', $status)->count() }})@endif</span>
                                @endforeach
                                <span class="crsv-when">{{ $past ? 'Done' : ($ongoing ? 'Ongoing' : $nextDay->start_time->diffForHumans()) }}</span>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach

        <div class="pk-pagination">{{ $bookings->links() }}</div>
    @else
        <div class="pk-empty">
            <span class="pk-empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 012-2h10a2 2 0 012 2z"/></svg></span>
            <h3>{{ $hasFilters ? 'No matching reservations' : 'No active reservations at this time.' }}</h3>
            <p>{{ $hasFilters ? 'Nothing matches these filters. Try clearing them.' : 'Approved facility requests show up here once they are reserved.' }}</p>
            <a href="{{ route('college.requests.facilities.create') }}" class="pk-btn u-mt-6">Request a facility</a>
        </div>
    @endif
</div>
@endsection
