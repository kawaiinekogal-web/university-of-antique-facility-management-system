@extends('layouts.app')

@section('title', 'Request Submitted – UA Facility Management System')

@section('content')
@include('layouts.partials.page-kit')
@php
    $code = $submission->ticket_code;
    $name = trim((string) ($submission->payload['client_name'] ?? ''));
    $email = trim((string) ($submission->payload['email'] ?? ''));
@endphp

<div class="pk-page pr-done">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.webp') }}')">
        <div>
            <p class="pk-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
                Request sent to GSU
            </p>
            <h1>Thank you{{ $name !== '' ? ', ' . $name : '' }}!</h1>
            <p class="pk-hero-sub">Your facility request was received. Keep your ticket code to check its status.</p>
            @if (session('tracking_email_sent'))
                <p class="pk-hero-sub">We sent your tracking details to <strong>{{ $email }}</strong>. You can also save your ticket code below.</p>
            @else
                <p class="pk-hero-sub">We couldn't email your tracking details{{ $email !== '' ? ' to ' . $email : '' }}. Save your ticket code below.</p>
            @endif
        </div>
        <div class="pk-hero-actions">
            <button type="button" class="pk-btn" data-ticket-open>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7a2 2 0 012-2h12a2 2 0 012 2v3a2 2 0 000 4v3a2 2 0 01-2 2H6a2 2 0 01-2-2v-3a2 2 0 000-4z"/><path d="M13 5v2M13 11v2M13 17v2"/></svg>
                View ticket
            </button>
        </div>
    </section>

    <section class="pr-steps" aria-label="What happens next">
        <div class="pr-step">
            <span class="pr-step-num">1</span>
            <div>
                <h2>Save your ticket code</h2>
                <p class="pr-code">{{ $code }}</p>
                <p>Keep this code to check your request status and upload payment receipts after approval.</p>
            </div>
        </div>
        <div class="pr-step">
            <span class="pr-step-num">2</span>
            <div>
                <h2>Wait for approval</h2>
                <p>GSU will review your request. Payment details are shown only after approval.</p>
            </div>
        </div>
        <div class="pr-step">
            <span class="pr-step-num">3</span>
            <div>
                <h2>Pay after approval</h2>
                <p>
                    Track with <strong>{{ $code }}</strong>. Once approved, download the completed form, take it to the cashier to pay, then upload the receipt image or PDF in the tracker for GSU to verify.
                </p>
                <a href="{{ route('home') }}#track" class="pr-link">Go to Track a request →</a>
            </div>
        </div>
    </section>

    <div class="pr-actions">
        <a href="{{ route('home') }}" class="pk-btn-outline">Back to home</a>
        <a href="{{ route('public.request.create') }}" class="pk-btn">Request another facility</a>
    </div>
</div>

@include('layouts.partials.request-ticket', ['submission' => $submission, 'autoOpen' => true])
@endsection
