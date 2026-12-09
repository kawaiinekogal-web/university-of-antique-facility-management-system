{{-- Request form step: venue availability board (multi-select). Driven by partials.request-form.script
     (or admin.bookings.partials.booking-picker-script on the admin pages).
     Params: $step, $scheduleStep (for the "pick a date" hint), $facilities (ordered collection),
             $showRates (guests only: published rate + data-rental-fee), $isMine (optional fn(Facility): bool), $mineLabel,
             $afterView (optional view rendered under the board, e.g. the guest fee breakdown). --}}
@php
    $showRates ??= false;
    $isMine ??= null;
    $mineLabel ??= null;
    $selectedFacilityIds = array_map('intval', (array) old('facility_ids', old('facility_id') ? [old('facility_id')] : ($selectedFacilityIds ?? [])));
@endphp
<div class="pk-step" data-single-day-step="venues" data-request-flow-step="venues">
    <span class="pk-step-num">{{ $step }}</span>
    <div>
        <h2>Venues <span class="pk-req u-text-danger">*</span></h2>
        <p class="pk-step-intro">Select facilities for the same schedule. Existing reservations block overlapping times; non-overlapping times remain available.</p>
        @if ($facilities->isEmpty())
            <p class="u-mb-4 u-rounded-xl u-border u-border-amber-200 u-bg-amber-50 u-p-4 u-text-sm" role="status">
                No venues are currently available to request. Please contact GSU Facility Management.
            </p>
        @else
            @include('partials.request-form.venue-preview')
        @endif
        <div class="vb-head">
            <span class="vb-day" id="vb-day">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                <span id="vb-day-text" data-idle="Pick a date in step {{ $scheduleStep }} to see booked times">Pick a date in step {{ $scheduleStep }} to see booked times</span>
            </span>
            <span class="vb-key" aria-hidden="true">
                <span><i class="u-bg-success"></i>Available</span>
                <span><i class="u-bg-warn"></i>Partly booked · AM or PM only</span>
                <span><i class="u-bg-danger"></i>Fully booked · whole day</span>
            </span>
        </div>
        <div class="vb-actions" aria-label="Venue selection">
            <div class="vb-multiple-mode">
                <label class="pk-check" for="allow-multiple-venues">
                    <input type="checkbox" name="allow_multiple_venues" id="allow-multiple-venues" value="1"
                           @checked(old('allow_multiple_venues', count($selectedFacilityIds) > 1))>
                    <span>Allow multiple venues</span>
                </label>
                <p class="pk-help" id="venue-selection-mode-help" role="status">Choose one venue. Selecting another replaces the current selection.</p>
            </div>
            <button type="button" class="pk-btn-outline" id="venues-clear-all">Clear selection</button>
        </div>
        <div class="vb-grid" role="group" aria-label="Venues">
            @foreach ($facilities as $facility)
                @php
                    $isUnavailable = in_array($facility->availability_status, ['unavailable', 'maintenance'], true);
                    $statusLabel = $facility->availability_status === 'maintenance' ? 'Under Maintenance' : 'Unavailable';
                    $owner = match ($facility->owner_type) { 'gsu' => 'GSU', 'college' => 'College (' . ($facility->owner_college ?? 'N/A') . ')', 'org' => 'Organization', default => ucfirst($facility->owner_type ?? '') };
                    $mine = $isMine && $isMine($facility);
                    $venueImages = collect([$facility->photo_url])
                        ->merge(collect($facility->gallery_images ?? [])->map(fn ($path) => asset('storage/' . $path)))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();
                @endphp
                <div class="vb-card" data-name="{{ $facility->name }}">
                    <input type="checkbox" name="facility_ids[]" id="venue-{{ $facility->id }}" value="{{ $facility->id }}"
                           data-name="{{ $facility->name }}"
                           data-venue-preview-input data-preview-images="{{ json_encode($venueImages, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}"
                           data-preview-location="{{ $facility->location }}"
                           @if ($showRates) data-rental-fee="{{ (float) (\App\Support\VenueRates::rateFor($facility->name) ?? 0) }}" @if (\App\Support\VenueRates::isPerHead($facility->name)) data-per-head="1" @endif @endif
                           data-capacity="{{ \App\Support\VenueRates::seatingCapacityFor($facility->name) }}"
                           data-equipment="{{ json_encode(\App\Support\VenueRates::suggestedEquipmentFor($facility->name)) }}"
                           {{ in_array($facility->id, $selectedFacilityIds, true) ? 'checked' : '' }}
                           {{ $isUnavailable ? 'disabled' : '' }}>
                    <label for="venue-{{ $facility->id }}">
                        <span class="vb-top">
                            <span class="u-minw-0">
                                <span class="vb-name">{{ $facility->name }}</span>
                                <span class="vb-owner">{{ $owner }}@if ($mine)<span class="vb-mine">{{ $mineLabel }}</span>@endif @if ($showRates)<span class="vb-rate">{{ preg_replace(['/₱\s+/u', '/\s*\/\s*/'], ['₱', ' / '], \App\Support\VenueRates::rateLabelFor($facility->name) ?? 'Rate set by GSU') }}</span>@endif</span>
                                @include('partials.facility-seating-capacity', ['facility' => $facility])
                            </span>
                            <span class="vb-count"><strong class="vb-count-num">–</strong><span>booked</span></span>
                        </span>
                        <span class="vb-slots" aria-live="polite"><span class="vb-idle">{{ $isUnavailable ? 'Not available for booking' : 'Pick a date to see times' }}</span></span>
                        <span class="vb-clash">This time conflicts with an existing reservation.</span>
                        <span class="vb-foot">
                            <span class="pk-pill {{ $isUnavailable ? ($facility->availability_status === 'maintenance' ? 'is-warn' : 'is-bad') : 'is-good' }} vb-status">{{ $isUnavailable ? $statusLabel : 'Available' }}</span>
                            <span class="u-row-6">
                                <span class="vb-pick"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg>Selected</span>
                            </span>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>
        @error('facility_ids')<p class="pr-err">{{ $message }}</p>@enderror
        @error('facility_ids.*')<p class="pr-err">{{ $message }}</p>@enderror
        <p class="pr-err" id="facility-selection-error" role="alert" hidden>Select at least one venue.</p>
        @isset($afterView) @include($afterView) @endisset
    </div>
</div>

@if ($facilities->isNotEmpty())
    <script>
        (() => {
            const previews = Array.from(document.querySelectorAll('[data-venue-preview]'));
            const form = previews[0]?.closest('form');
            if (!previews.length || !form) return;
            const dailySchedule = form.querySelector('#daily-schedule-container');
            const selectedVenueInputs = () => {
                const selector = dailySchedule && !dailySchedule.hidden
                    ? '#daily-schedule-cards [data-venue-preview-input]:checked'
                    : '.vb-grid [data-venue-preview-input]:checked';
                const seen = new Set();
                return Array.from(form.querySelectorAll(selector)).filter(input => {
                    if (seen.has(input.value)) return false;
                    seen.add(input.value);
                    return true;
                });
            };

            previews.forEach(preview => {
                if (preview.dataset.previewInitialized === 'true') return;
                preview.dataset.previewInitialized = 'true';

                const image = preview.querySelector('[data-preview-image]');
                const empty = preview.querySelector('[data-preview-empty]');
                const name = preview.querySelector('[data-preview-name]');
                const location = preview.querySelector('[data-preview-location]');
                const previous = preview.querySelector('[data-preview-prev]');
                const next = preview.querySelector('[data-preview-next]');
                const count = preview.querySelector('[data-preview-count]');
                const venueNavigation = preview.querySelector('[data-preview-venue-nav]');
                const previousVenue = preview.querySelector('[data-preview-venue-prev]');
                const nextVenue = preview.querySelector('[data-preview-venue-next]');
                const venueCount = preview.querySelector('[data-preview-venue-count]');
                let activeVenueId = null;
                let images = [];
                let imageIndex = 0;

                function renderVenueNavigation() {
                    const selected = selectedVenueInputs();
                    const activeIndex = selected.findIndex(input => input.value === activeVenueId);
                    venueNavigation.hidden = selected.length < 2;
                    venueCount.textContent = `Venue ${Math.max(activeIndex, 0) + 1} of ${selected.length}`;
                }

                function renderImage() {
                    if (!images.length) {
                        image.hidden = true;
                        image.removeAttribute('src');
                        empty.hidden = false;
                        empty.textContent = 'No photos are available for this venue yet.';
                        previous.hidden = true;
                        next.hidden = true;
                        count.hidden = true;
                        renderVenueNavigation();
                        return;
                    }

                    const source = images[imageIndex];
                    image.dataset.currentSource = source;
                    image.src = source;
                    image.alt = `${name.textContent}, photo ${imageIndex + 1}`;
                    image.hidden = false;
                    empty.hidden = true;
                    previous.hidden = images.length < 2;
                    next.hidden = images.length < 2;
                    count.hidden = images.length < 2;
                    count.textContent = `${imageIndex + 1} / ${images.length}`;
                    renderVenueNavigation();
                }

                image.addEventListener('error', () => {
                    empty.hidden = false;
                    empty.textContent = 'This photo could not be loaded.';
                    image.hidden = true;
                });

                function showVenue(input) {
                    activeVenueId = input?.value ?? null;
                    if (!input) {
                        images = [];
                        imageIndex = 0;
                        name.textContent = 'Choose a venue';
                        location.textContent = 'Its photos and location will appear here.';
                        renderImage();
                        empty.textContent = 'Select a venue to preview its photos.';
                        return;
                    }

                    name.textContent = input.dataset.name || 'Selected venue';
                    location.textContent = input.dataset.previewLocation || 'Location not provided';
                    images = JSON.parse(input.dataset.previewImages || '[]')
                        .filter(source => typeof source === 'string' && source.length > 0);
                    imageIndex = 0;
                    renderImage();
                }

                function moveVenue(direction) {
                    const selected = selectedVenueInputs();
                    if (selected.length < 2) return;

                    const activeIndex = selected.findIndex(input => input.value === activeVenueId);
                    const index = activeIndex < 0 ? 0 : activeIndex;
                    showVenue(selected[(index + direction + selected.length) % selected.length]);
                }

                function showInitialSelection() {
                    const selected = selectedVenueInputs()[0];
                    showVenue(selected || null);
                }

                form.addEventListener('change', event => {
                    const input = event.target;
                    if (!input.matches?.('[data-venue-preview-input]')) return;

                    if (input.checked) {
                        showVenue(input);
                    } else if (activeVenueId === input.value) {
                        showVenue(selectedVenueInputs().at(-1) || null);
                    } else {
                        renderVenueNavigation();
                    }
                });
                form.addEventListener('venue-preview:refresh', showInitialSelection);

                previousVenue.addEventListener('click', () => moveVenue(-1));
                nextVenue.addEventListener('click', () => moveVenue(1));
                previous.addEventListener('click', () => {
                    imageIndex = (imageIndex - 1 + images.length) % images.length;
                    renderImage();
                });
                next.addEventListener('click', () => {
                    imageIndex = (imageIndex + 1) % images.length;
                    renderImage();
                });

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', showInitialSelection, { once: true });
                } else {
                    showInitialSelection();
                }
            });
        })();
    </script>
@endif
