@extends('layouts.org')

@section('org-content')
@include('layouts.partials.page-kit')
@php
    $minActivityDate = now()->addDays(30)->toDateString(); // same rule as StoreFacilitiesUtilizationRequest
    // "Noted by" (required): a college Dean or Program Head, or someone else with their position
    $notedOld = (string) old('noted_signatory_id', '');
    $eventTypes = ['General assembly', 'Seminar', 'Meeting', 'Workshop', 'Sports event', 'Program', 'Outreach'];
@endphp

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/paghiusa-hall.jpg') }}')">
        <div>
            <h1>Facilities Utilization Request</h1>
            <p class="pk-hero-sub">Submit a request for facility and equipment usage. Date of request will be recorded automatically after submission.</p>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('org.requests.facilities.index') }}" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                My requests
            </a>
        </div>
    </section>


    <div class="pk-form-layout">
        <form method="POST" action="{{ route('org.requests.facilities.store') }}" class="pk-form-card" id="request-form" enctype="multipart/form-data" data-form-wizard>
            @include('partials.form-errors', ['form' => 'request-form'])
            @csrf

            @include('partials.request-form.schedule', ['step' => '01'])

            @include('partials.request-form.venues', ['step' => '02', 'scheduleStep' => 1, 'facilities' => collect($coreFacilities ?? [])->values()])

            @include('partials.request-form.equipment', ['step' => '03'])

            {{-- Purpose + Noted by --}}
            <div class="pk-step">
                <span class="pk-step-num">04</span>
                <div>
                    <h2>Purpose &amp; signatory</h2>
                    <p class="pk-step-intro">Tell GSU what the event is, then choose the Dean or Program Head who will note your request.</p>

                    @include('partials.request-form.purpose', ['eventTypes' => $eventTypes, 'placeholder' => 'e.g., General assembly — Orientation for new members'])

                    <div class="pp-block">
                        <p class="pp-title"><span class="pp-title-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>Who will note it?</p>
                        <p class="pp-sub">Organization requests are normally noted by a college <strong>Dean</strong> or <strong>Program Head</strong>, even if you're the Governor or another officer. Choose a saved signatory, enter someone else, or mark this as not applicable to use your name.</p>
                        <label class="pk-check u-mb-8">
                            <input type="checkbox" name="noted_signatory_na" id="noted-signatory-na" value="1" @checked(old('noted_signatory_na'))>
                            <span>Not applicable — use {{ auth()->user()->name }} as “Noted by”</span>
                        </label>

                        @error('noted_signatory_name')<p class="pk-error sg-error">{{ $message }}</p>@enderror
                        @error('noted_signatory_position')<p class="pk-error sg-error">{{ $message }}</p>@enderror

                        @php
                            $legacyNoted = in_array($notedOld, ['dean', 'program_head'], true);
                            $manualNoted = $notedOld === 'custom' || $legacyNoted;
                        @endphp
                        <div class="pk-field" id="noted-select-field">
                            <label for="noted_signatory_id" class="pk-label">Choose a Dean or Program Head <span class="pk-req">*</span></label>
                            <select name="noted_signatory_id" id="noted_signatory_id" class="pk-input" required>
                                <option value="" disabled @selected($notedOld === '')>Choose a signatory or mark not applicable above</option>
                                {{-- Grouped by college so requesters can find their own --}}
                                @foreach ($collegeSignatories->groupBy(fn ($s) => $s->unit ?: 'Other') as $unit => $group)
                                    <optgroup label="{{ $unit }}">
                                        @foreach ($group as $signatory)
                                            <option value="{{ $signatory->type }}:{{ $signatory->id }}" @selected($notedOld === $signatory->type . ':' . $signatory->id)>
                                                {{ $signatory->name }} — {{ $signatory->type === 'dean' ? 'Dean' : 'Program Head' }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                                @if ($legacyNoted)
                                    <option value="{{ $notedOld }}" selected>{{ $notedOld === 'dean' ? 'Dean' : 'Program Head' }} (previous selection)</option>
                                @endif
                                <option value="custom" @selected($notedOld === 'custom')>Someone else (enter position and name)</option>
                            </select>
                            @error('noted_signatory_id')<p class="pk-error sg-error">{{ $message }}</p>@enderror
                        </div>
                        <div id="noted-custom-fields" class="sg-type--pair" @if (!$manualNoted) hidden @endif>
                            <label class="pk-field">
                                <span class="pk-label">Position <span class="pk-req">*</span></span>
                                <input type="text" name="noted_signatory_position" class="pk-input" data-noted-for="custom" maxlength="120" autocomplete="organization-title"
                                       placeholder="e.g. OIC Dean" value="{{ old('noted_signatory_position') }}" @if (!$notedOld || $notedOld !== 'custom') disabled @endif @if ($notedOld === 'custom') required @endif>
                            </label>
                            <label class="pk-field">
                                <span class="pk-label">Name <span class="pk-req">*</span></span>
                                <input type="text" name="noted_signatory_name" class="pk-input" data-noted-for="custom" maxlength="255" autocomplete="name"
                                       placeholder="Their name" value="{{ old('noted_signatory_name') }}" @if (!$manualNoted) disabled @endif required>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            @include('partials.request-form.documents', ['step' => '05'])

            {{-- Submit --}}
            <div class="pk-form-actions">
                <a href="{{ route('org.requests.facilities.index') }}" class="pk-btn-outline">Cancel</a>
                <button type="submit" id="submitBtn" class="pk-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/></svg>
                    <span>Submit Request</span>
                </button>
            </div>
        </form>

        <aside class="pk-aside" aria-label="Request summary">
            @include('partials.request-form.summary', ['label' => 'Request summary'])
        </aside>
    </div>
</div>

@include('partials.request-form.script', ['formId' => 'request-form'])
<script>
// Managed signatories supply their saved names; custom entries need a name and position.
(function () {
    const notedSelect = document.getElementById('noted_signatory_id');
    const customFields = document.getElementById('noted-custom-fields');
    const customName = document.querySelector('[name="noted_signatory_name"]');
    const customPosition = document.querySelector('[name="noted_signatory_position"]');
    const notApplicable = document.getElementById('noted-signatory-na');

    function updateNotedUI() {
        const selected = notedSelect.value;
        const isCustom = selected === 'custom';
        const isLegacy = ['dean', 'program_head'].includes(selected);
        const useCustomFields = isCustom || isLegacy;
        const disabled = notApplicable.checked;

        notedSelect.disabled = disabled;
        // Not applicable: hide the whole picker so nothing looks still required
        document.getElementById('noted-select-field').hidden = disabled;
        customFields.hidden = disabled || !useCustomFields;
        customName.disabled = disabled || !useCustomFields;
        customName.required = !disabled && useCustomFields;
        customPosition.disabled = disabled || !isCustom;
        customPosition.required = !disabled && isCustom;
    }

    notedSelect.addEventListener('change', updateNotedUI);
    notApplicable.addEventListener('change', updateNotedUI);
    updateNotedUI();
})();
</script>
@include('partials.venue-equipment-suggest')
@include('partials.facility-time-availability')
@endsection
