@extends('layouts.app')

@section('title', 'Verify your email – UA Facility Management System')
@section('main-content-class', 'w-full')

@section('content')
<div class="login-page-wrapper" style="--login-hero-image: url('{{ asset('img/facilities/grand-stand.jpg') }}')">
    <div class="login-container">
        <a href="{{ route('logout') }}" class="home-return-link"
           onclick="event.preventDefault(); document.getElementById('verification-logout').submit();">
            Sign out
        </a>
        <div class="login-card">
            <div class="login-header">
                <img src="{{ asset('img/facilities/UA-logo.png') }}" alt="University of Antique Logo" class="login-logo">
                <h1>Verify your email</h1>
                <p>We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Open it to finish activating your account.</p>
            </div>
            @if (session('status'))
                <div class="fms-alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="fms-alert-error" role="alert">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="login-btn">Resend verification email</button>
            </form>
            <form id="verification-logout" method="POST" action="{{ route('logout') }}" hidden>
                @csrf
            </form>
        </div>
    </div>
</div>
@endsection
