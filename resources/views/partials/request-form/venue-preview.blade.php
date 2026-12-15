{{-- Photo-only preview of the selected venue. Name and location stay for screen readers (they also feed the photo's alt text). --}}
<section class="venue-preview-card" data-venue-preview aria-label="Selected venue photos">
    <div class="venue-preview-media">
        <img data-preview-image alt="" hidden>
        <div class="venue-preview-empty" data-preview-empty>Select a venue to preview its photos.</div>
        <button class="venue-preview-arrow" type="button" data-preview-prev aria-label="Previous venue photo" hidden>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <button class="venue-preview-arrow" type="button" data-preview-next aria-label="Next venue photo" hidden>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </button>
        <span class="venue-preview-count" data-preview-count hidden></span>
        <div class="venue-preview-venue-nav" data-preview-venue-nav hidden role="group" aria-label="Navigate selected venues">
            <button class="venue-preview-venue-button" type="button" data-preview-venue-prev aria-label="Previous selected venue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <span data-preview-venue-count aria-live="polite"></span>
            <button class="venue-preview-venue-button" type="button" data-preview-venue-next aria-label="Next selected venue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </button>
        </div>
    </div>
    <div class="venue-preview-details" aria-live="polite">
        <h3 data-preview-name>Choose a venue</h3>
        <p data-preview-location>Its photos and location will appear here.</p>
    </div>
</section>
