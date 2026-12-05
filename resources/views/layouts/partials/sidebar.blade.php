@php
    $portalTitle = $portalTitle ?? 'Portal';
    $portalSubtitle = $portalSubtitle ?? null;
    $sections = $sections ?? [];
    $footer = $footer ?? null;
    $collapsible = $collapsible ?? false; // opt-in: UA logo + in-sidebar burger (admin layout)
@endphp

<aside class="fms-sidebar" aria-label="Main navigation">
    {{-- Inline style: app.css paints this border with a layered !important that page CSS can't override --}}
    <div class="fms-sidebar-header {{ $collapsible ? 'fms-sidebar-header--brand' : '' }}" @if ($collapsible) style="border-bottom-color: transparent !important;" @endif>
        @if ($collapsible)
            <button type="button" class="fms-sidebar-logo" aria-label="Expand navigation" title="Expand navigation">
                <img src="{{ asset('img/facilities/UA-logo.png') }}" alt="">
            </button>
            <div class="fms-sidebar-heading">
                <p class="fms-sidebar-title">{{ $portalTitle }}</p>
                @if ($portalSubtitle)
                    <p class="fms-sidebar-subtitle">{{ $portalSubtitle }}</p>
                @endif
            </div>
            <button type="button" class="fms-sidebar-burger" aria-label="Minimize navigation" title="Minimize navigation">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line class="l1" x1="4" y1="7" x2="20" y2="7"/><line class="l2" x1="4" y1="12" x2="20" y2="12"/><line class="l3" x1="4" y1="17" x2="20" y2="17"/></svg>
            </button>
        @else
            <p class="fms-sidebar-title">{{ $portalTitle }}</p>
            @if ($portalSubtitle)
                <p class="fms-sidebar-subtitle">{{ $portalSubtitle }}</p>
            @endif
        @endif
    </div>

    {{-- NAV GROUPS --}}
    <nav class="fms-sidebar-nav">
        @foreach ($sections as $section)
            @php
                $sectionActive = collect($section['links'] ?? [])->contains(function ($link) {
                    foreach ((array) ($link['routes'] ?? $link['route'] ?? []) as $pattern) {
                        if ($pattern && request()->routeIs($pattern)) {
                            return true;
                        }
                    }

                    return false;
                });
            @endphp
            <details class="fms-nav-group" @if ($sectionActive || !empty($section['always_open'])) open @endif>
                @if (!empty($section['heading']))
                    <summary class="fms-nav-group-title">
                        <span>{{ $section['heading'] }}</span>
                        <svg class="fms-nav-group-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </summary>
                @endif

                @if (!empty($section['links']))
                    <ul class="fms-nav-list">
                        @foreach ($section['links'] as $link)
                            @php
                                $route    = $link['route']  ?? null;
                                $patterns = (array)($link['routes'] ?? $route);
                                $isActive = false;
                                foreach ($patterns as $pattern) {
                                    if ($pattern && request()->routeIs($pattern)) {
                                        $isActive = true;
                                        break;
                                    }
                                }
                            @endphp
                            <li>
                                <a href="{{ $route ? route($route) : '#' }}"
                                   class="fms-nav-link {{ $isActive ? 'fms-nav-link-active' : '' }}"
                                   @if ($isActive) aria-current="page" @endif>
                                    @if (!empty($link['icon']))
                                        <svg class="fms-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $link['icon'] !!}</svg>
                                    @endif
                                    {{ $link['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </details>
        @endforeach
    </nav>

    <div class="mt-auto border-t border-black p-4 text-sm flex flex-col gap-4 bg-white">
        @if ($footer)
            <div class="leading-tight text-neutral-800">
                {!! $footer !!}
            </div>
        @endif

        <div class="theme-switcher" role="group" aria-label="Color theme">
            <button type="button" data-theme-choice="light" aria-pressed="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"/></svg>
                Light
            </button>
            <button type="button" data-theme-choice="dark" aria-pressed="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 15.2A9 9 0 118.8 3 7 7 0 0021 15.2z"/></svg>
                Dark
            </button>
        </div>

        <form method="POST" action="{{ route('logout') }}" class="m-0">
            @csrf
            <button type="submit" class="text-left w-full text-black font-medium hover:underline flex items-center">
                @if ($collapsible)
                    <svg class="fms-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                @endif
                Logout
            </button>
        </form>
    </div>
</aside>