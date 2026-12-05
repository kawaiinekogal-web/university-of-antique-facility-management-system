@extends('layouts.app')

@section('title', $facility->name . ' Schedule – UA Facility Management System')

@section('main-content-class', 'w-full')

@section('content')
<div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wide text-neutral-500">Facility schedule</p>
            <h1 class="mt-1 text-3xl font-bold text-neutral-900">{{ $facility->name }}</h1>
            <p class="mt-2 text-neutral-600">See days this venue has reservations. Select a month to view its schedule.</p>
        </div>
        <a class="ul-text-link" href="{{ route('home') }}#facilities">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
            Back
        </a>
    </header>
    <section id="calendar">
        @include('public.calendar', [
            'hideCalendarHeading' => true,
            'calendarRoute' => 'public.facility-calendar',
            'calendarRouteParams' => ['facility' => $facility],
        ])
    </section>
</div>
@endsection
