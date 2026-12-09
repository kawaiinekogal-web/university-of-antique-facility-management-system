@extends('layouts.app')

@section('title', $facility->name . ' Schedule – UA Facility Management System')

@section('content')
@include('layouts.partials.page-kit')
<div class="pk-page fc-page">
    <section class="pk-hero" style="--pk-img: url('{{ $facility->photo_url ?? asset('img/facilities/paghiusa-hall.webp') }}')">
        <div>
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                Facility schedule
            </p>
            <h1>{{ $facility->name }}</h1>
            <p class="pk-hero-sub">See the days this venue is already reserved. Use the arrows to change the month.</p>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('home') }}#facilities" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                Back
            </a>
            <a href="{{ route('public.request.create') }}" class="pk-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Request a facility
            </a>
        </div>
    </section>
    <section id="calendar">
        @include('public.calendar', [
            'hideCalendarHeading' => true,
            'calendarRoute' => 'public.facility-calendar',
            'calendarRouteParams' => ['facility' => $facility],
        ])
    </section>
</div>
@endsection
