@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')
@php
    $titleValue = old('welcome_title', $title);
    $textValue  = old('welcome_text', $text);
@endphp
<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">Administration</p>
            <h1>Homepage Welcome</h1>
            <p class="pk-hero-sub">Edit the welcome heading and introduction shown on the public homepage.</p>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('home') }}#about" class="pk-btn-ghost" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
                View on homepage<span class="u-sr-only"> (opens in a new tab)</span>
            </a>
        </div>
    </section>

    <div class="hs-layout">
        {{-- Editor --}}
        <section class="pk-card hs-editor" aria-labelledby="hs-editor-title">
            <header class="hs-card-head">
                <h2 id="hs-editor-title">Welcome section</h2>
                <p>Appears under the photo banner on the homepage, beside the staff sign-in cards.</p>
            </header>
            <form method="POST" action="{{ route('admin.settings.update') }}" class="hs-form" id="hs-form">
                @csrf
                @method('PUT')
                <div class="pk-field">
                    <div class="hs-label-row">
                        <label class="pk-label" for="welcome_title">Heading</label>
                        <span class="hs-count" id="welcome_title-count" aria-hidden="true"></span>
                    </div>
                    <input class="pk-input" id="welcome_title" name="welcome_title" required maxlength="120" value="{{ $titleValue }}" aria-describedby="welcome_title-help" data-hs-preview="hs-preview-title" @error('welcome_title') aria-invalid="true" @enderror>
                    @error('welcome_title')<p class="pk-error">{{ $message }}</p>@enderror
                    <p class="pk-help" id="welcome_title-help">A short greeting. Keep it to one line, e.g. “Kruhay Bambuhay!”</p>
                </div>
                <div class="pk-field">
                    <div class="hs-label-row">
                        <label class="pk-label" for="welcome_text">Introduction</label>
                        <span class="hs-count" id="welcome_text-count" aria-hidden="true"></span>
                    </div>
                    <textarea class="pk-input hs-textarea" id="welcome_text" name="welcome_text" required rows="7" maxlength="3000" aria-describedby="welcome_text-help" data-hs-preview="hs-preview-text" @error('welcome_text') aria-invalid="true" @enderror>{{ $textValue }}</textarea>
                    @error('welcome_text')<p class="pk-error">{{ $message }}</p>@enderror
                    <p class="pk-help" id="welcome_text-help">Two or three sentences read best. Visitors see it before choosing a venue.</p>
                </div>
                <div class="hs-actions">
                    <button class="pk-btn" type="submit">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                        <span>Save homepage content</span>
                    </button>
                    <p class="hs-state" id="hs-state" aria-live="polite">No unsaved changes</p>
                </div>
            </form>
        </section>

        {{-- Live preview: same copy, homepage typography --}}
        <aside class="pk-card hs-preview" aria-labelledby="hs-preview-label">
            <header class="hs-card-head">
                <h2 id="hs-preview-label">Preview</h2>
                <p>Updates as you type. Nothing changes on the homepage until you save.</p>
            </header>
            <div class="hs-preview-frame">
                <h3 class="hs-preview-title" id="hs-preview-title">{{ $titleValue }}</h3>
                <p class="hs-preview-text" id="hs-preview-text">{{ $textValue }}</p>
                <span class="hs-preview-link" aria-hidden="true">See venue rates
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </span>
            </div>
        </aside>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('hs-form');
    const state = document.getElementById('hs-state');
    const fields = [...form.querySelectorAll('[data-hs-preview]')];
    const saved = fields.map((field) => field.value);
    const sync = () => {
        fields.forEach((field) => {
            const left = field.maxLength - field.value.length;
            const count = document.getElementById(field.id + '-count');
            count.textContent = `${field.value.length} / ${field.maxLength}`;
            count.classList.toggle('is-near', left <= Math.max(10, field.maxLength * 0.1));
            // Empty fields preview as a placeholder so the layout never collapses
            const target = document.getElementById(field.dataset.hsPreview);
            target.textContent = field.value.trim() || (field.tagName === 'INPUT' ? 'Your heading' : 'Your introduction text');
            target.classList.toggle('is-empty', !field.value.trim());
        });
        const dirty = fields.some((field, i) => field.value !== saved[i]);
        state.textContent = dirty ? 'Unsaved changes' : 'No unsaved changes';
        state.classList.toggle('is-dirty', dirty);
    };
    form.addEventListener('input', sync);
    sync();
})();
</script>
@endsection
