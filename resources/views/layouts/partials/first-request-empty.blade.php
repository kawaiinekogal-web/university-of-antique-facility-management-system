{{-- Shown on the college/org dashboards instead of a row of zeroes when the unit has no facility requests yet.
     Param: $createUrl (the portal's new-request route). --}}
<div class="pk-empty cd-first-request">
    <span class="pk-empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v5M9.5 15.5h5"/></svg></span>
    <h3>No facility requests yet</h3>
    <p>Pick a date and venue, and GSU will review it. Each request shows here as it moves from submitted to reserved.</p>
    <a href="{{ $createUrl }}" class="pk-btn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Make your first request</span>
    </a>
</div>
