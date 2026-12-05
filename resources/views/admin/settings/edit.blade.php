@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')
<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">Administration</p>
            <h1>Homepage Welcome</h1>
            <p class="pk-hero-sub">Edit the welcome heading and introduction shown on the public homepage.</p>
        </div>
    </section>
    <section class="pk-card u-p-20">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="pk-form-grid">
            @csrf
            @method('PUT')
            <label class="pk-field" style="grid-column:1/-1">
                <span class="pk-label">Welcome heading</span>
                <input class="pk-input" name="welcome_title" required maxlength="120" value="{{ old('welcome_title', $title) }}">
            </label>
            <label class="pk-field" style="grid-column:1/-1">
                <span class="pk-label">Welcome text</span>
                <textarea class="pk-input" name="welcome_text" required rows="7" maxlength="3000">{{ old('welcome_text', $text) }}</textarea>
            </label>
            <button class="pk-btn" type="submit">Save homepage content</button>
        </form>
    </section>
</div>
@endsection
