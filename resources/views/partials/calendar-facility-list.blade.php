<div class="cal-facility-list">
    @forelse ($facilities as $facility)
        <span class="cal-facility-item">
            @if ($facility->photo_url)
                <img class="cal-facility-thumb" src="{{ $facility->photo_url }}" alt="" loading="lazy">
            @else
                <span class="cal-facility-thumb cal-facility-placeholder" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h1M14 10h1M9 14h1M14 14h1M10 21v-4h4v4"/></svg>
                </span>
            @endif
            <span class="cal-facility-name">{{ $facility->name }}</span>
        </span>
    @empty
        <span>Facility</span>
    @endforelse
</div>
