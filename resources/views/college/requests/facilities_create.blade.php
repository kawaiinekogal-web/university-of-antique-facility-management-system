@extends('layouts.college')

@section('college-content')
@include('layouts.partials.page-kit')
@php
    $minActivityDate = now()->addDays(30)->toDateString(); // same rule as StoreFacilitiesUtilizationRequest
    $signatoryCards = collect();
    foreach ([['deans', 'dean', 'Dean'], ['programHeads', 'program_head', 'Program Head'], ['presidents', 'president', 'President'], ['advisers', 'adviser', 'Adviser']] as [$var, $prefix, $role]) {
        foreach (($$var ?? []) as $sig) {
            $signatoryCards->push(['value' => $prefix . ':' . $sig->id, 'name' => $sig->name, 'role' => $role, 'unit' => $sig->unit]);
        }
    }
    $notedOld = (string) old('noted_signatory_id', '');
    $eventTypes = ['Seminar', 'Meeting', 'Workshop', 'Ceremony', 'Thesis defense', 'Sports event', 'Program'];
@endphp

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/paghiusa-hall.jpg') }}')">
        <div>
            <h1>Facilities Utilization Request</h1>
            <p class="pk-hero-sub">Submit a request for facility and equipment usage. Date of request will be recorded automatically after submission.</p>
        </div>
        <div class="pk-hero-actions">
            <a href="{{ route('college.requests.index') }}" class="pk-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                Back
            </a>
        </div>
    </section>


    <div class="pk-form-layout">
        <form method="POST" action="{{ route('college.requests.facilities.store') }}" class="pk-form-card" id="request-form" enctype="multipart/form-data" data-form-wizard>
            @include('partials.form-errors', ['form' => 'request-form'])
            @csrf

            @include('partials.request-form.schedule', ['step' => '01'])

            @php
                $myCollege = strtolower(trim((string) (auth()->user()->college_name ?? '')));
                $isMine = fn ($f) => $myCollege !== '' && strtolower(trim((string) $f->owner_college)) === $myCollege;
            @endphp
            {{-- Your college's facilities first, otherwise the order the controller gave --}}
            @include('partials.request-form.venues', [
                'step' => '02', 'scheduleStep' => 1, 'isMine' => $isMine, 'mineLabel' => 'Your college',
                'facilities' => collect($coreFacilities ?? [])->sortBy(fn ($f) => $isMine($f) ? 0 : 1)->values(),
            ])

            @include('partials.request-form.equipment', ['step' => '03'])

            {{-- Purpose + Noted by --}}
            <div class="pk-step">
                <span class="pk-step-num">04</span>
                <div>
                    <h2>Purpose &amp; signatory</h2>
                    <p class="pk-step-intro">Tell GSU what the event is, then choose who will note your request.</p>

                    @include('partials.request-form.purpose', ['eventTypes' => $eventTypes, 'placeholder' => 'e.g., Seminar — Research colloquium for 4th-year CCIS students'])

                    <div class="pp-block">
                        <p class="pp-title"><span class="pp-title-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>Who will note it?</p>
                        <p class="pp-sub">Choose a saved signatory, enter someone else, or mark this as not applicable to use your name.</p>
                        <label class="pk-check u-mb-8">
                            <input type="checkbox" name="noted_signatory_na" id="noted-signatory-na" value="1" @checked(old('noted_signatory_na'))>
                            <span>Not applicable — use {{ auth()->user()->name }} as “Noted by”</span>
                        </label>
                        <div class="pk-field">
                            <label for="noted_signatory_id" class="pk-label">Choose a signatory <span class="pk-req">*</span></label>
                            <select name="noted_signatory_id" id="noted_signatory_id" class="pk-input" required>
                                <option value="" disabled @selected($notedOld === '')>Choose a signatory or mark not applicable above</option>
                                @foreach ($signatoryCards as $card)
                                    @php
                                        $optionLabel = $card['name'] . ' — ' . $card['role'];
                                        if ($card['unit'] && ! \Illuminate\Support\Str::contains($card['name'], $card['unit'])) {
                                            $optionLabel .= ' · ' . $card['unit'];
                                        }
                                    @endphp
                                    <option value="{{ $card['value'] }}" @selected($notedOld === $card['value'])>{{ $optionLabel }}</option>
                                @endforeach
                                <option value="custom" @selected($notedOld === 'custom')>Someone else (enter name)</option>
                            </select>
                            @error('noted_signatory_id')<p class="pk-error sg-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="pk-field" id="noted-custom-field" @if ($notedOld !== 'custom') hidden @endif>
                            <label for="noted_signatory_custom" class="pk-label">Signatory name <span class="pk-req">*</span></label>
                            <input type="text" name="noted_signatory_custom" id="noted_signatory_custom" class="pk-input" data-noted-for="custom" maxlength="255" autocomplete="name" placeholder="Type their name" value="{{ old('noted_signatory_custom') }}" @if ($notedOld !== 'custom') disabled @endif>
                            @error('noted_signatory_custom')<p class="pk-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </div>

            @include('partials.request-form.documents', ['step' => '05'])

            {{-- Submit --}}
            <div class="pk-form-actions">
                <a href="{{ url()->previous() }}" class="pk-btn-outline">Cancel</a>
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
// The selected managed signatory supplies their saved name; only custom requires typing.
(function () {
    const select = document.getElementById('noted_signatory_id');
    const customField = document.getElementById('noted-custom-field');
    const customName = document.getElementById('noted_signatory_custom');
    const notApplicable = document.getElementById('noted-signatory-na');
    if (!select || !customField || !customName) return;

    function syncNotedSelection() {
        const isCustom = select.value === 'custom';
        customField.hidden = !isCustom;
        customName.disabled = !isCustom || !!notApplicable?.checked;
        customName.required = isCustom && !notApplicable?.checked;
        select.disabled = !!notApplicable?.checked;
    }

    select.addEventListener('change', syncNotedSelection);
    notApplicable?.addEventListener('change', syncNotedSelection);
    syncNotedSelection();
})();
</script>
@include('partials.venue-equipment-suggest')
@include('partials.facility-time-availability')
@endsection
