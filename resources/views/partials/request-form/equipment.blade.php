{{-- Request form step: equipment tiles (+/-1, +/-10), quick-start sets, "Other equipment" rows.
     Pre-filled from the venues' GSU packages by partials.venue-equipment-suggest. Needs $step. --}}
@php
$requestableEquipment = $requestableEquipment ?? collect();
$equipmentFields = [
    'qty_monobloc' => 'Monobloc Chair',
    'qty_table'    => 'Long Table',
    'qty_fan'      => 'Electric Fan',
    'qty_rostrum'  => 'Rostrum',
    'qty_flag'     => 'Flag & School Color',
    'qty_sound'    => 'Sound',
    'qty_led'      => 'LED Wall',
];
// Line icons for the equipment tiles
$equipmentIcons = [
    'qty_monobloc' => '<path d="M7 3h10v8H7z"/><path d="M5 11h14M7 11v10M17 11v10M7 16h10"/>',
    'qty_table'    => '<path d="M3 8h18M5 8v12M19 8v12M3 8l2-3h14l2 3"/>',
    'qty_fan'      => '<circle cx="12" cy="10" r="1.6"/><path d="M12 8.4c0-3 1-5 3-5s2 3-1.4 5.2M13.4 11c2.6 1.5 3.9 3.3 2.9 5s-3.4-.3-4-3.7M10.6 10.9c-2.6 1.5-4.8 1.6-5.8-.1s2-2.8 5.2-1.6"/><path d="M12 12v8M8 21h8"/>',
    'qty_rostrum'  => '<path d="M6 8h12l-1.5 13h-9z"/><path d="M4 5h16v3H4zM12 5V3"/>',
    'qty_flag'     => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
    'qty_sound'    => '<rect x="6" y="3" width="12" height="18" rx="2"/><circle cx="12" cy="14" r="3"/><circle cx="12" cy="7.5" r="1"/>',
    'qty_led'      => '<rect x="2" y="4" width="20" height="13" rx="1.5"/><path d="M8 21h8M12 17v4M6 8h4M6 11h7"/>',
];
@endphp
<div class="pk-step" data-single-day-step="equipment">
    <span class="pk-step-num">{{ $step }}</span>
    <div>
        <h2>Facilities / Equipment to be used</h2>
        <p class="pk-step-intro">Use the arrows beside the venue name to set quantities for each selected venue. Suggestions start from that venue's GSU package.</p>
        <div id="single-venue-equipment-widget" class="eq-venue-widget" data-venue-equipment-widget></div>
        <template id="venue-equipment-panel-template">
            <section class="eq-venue-panel" data-venue-equipment-panel>
                <div class="eq-quick">
                    <span class="eq-quick-label">Quick start for this venue</span>
                    <button type="button" data-preset='{"qty_monobloc":20,"qty_table":2,"qty_fan":2}'>Small meeting</button>
                    <button type="button" data-preset='{"qty_monobloc":100,"qty_table":4,"qty_rostrum":1,"qty_flag":1,"qty_sound":1}'>Seminar</button>
                    <button type="button" data-preset='{"qty_monobloc":300,"qty_table":10,"qty_fan":4,"qty_rostrum":1,"qty_flag":1,"qty_sound":1,"qty_led":1}'>Big program</button>
                    <button type="button" class="eq-quick-clear" data-preset='{}' aria-label="Clear all equipment quantities for this venue">Clear all</button>
                </div>
                <div class="eq-grid">
            @foreach($equipmentFields as $name => $label)
                <div class="eq-tile" data-field="{{ $name }}">
                    {{-- Same layout as a venue card: name left, count right, controls along the bottom --}}
                    <div class="eq-head">
                        <div class="eq-title">
                            <span class="eq-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $equipmentIcons[$name] !!}</svg></span>
                            <label class="eq-name">{{ $label }}</label>
                        </div>
                        <div class="eq-qty">
                            <input type="number" class="eq-count" data-equipment-field="{{ $name }}" min="0" inputmode="numeric" value="0" data-label="{{ $label }}">
                            <span class="eq-unit" data-equipment-unit>qty</span>
                        </div>
                    </div>
                    <div class="eq-ctrl">
                        <button type="button" class="eq-step" data-qty-delta="-10" aria-label="{{ $label }} minus 10">&minus;10</button>
                        <button type="button" class="eq-round" data-qty-delta="-1" aria-label="{{ $label }} minus 1">&minus;</button>
                        <button type="button" class="eq-round" data-qty-delta="1" aria-label="{{ $label }} plus 1">+</button>
                        <button type="button" class="eq-step" data-qty-delta="10" aria-label="{{ $label }} plus 10">+10</button>
                    </div>
                </div>
            @endforeach
                </div>
                <div class="eqo eq-catalog">
                    <div class="eqo-head">
                        <div>
                            <h4 class="eqo-title">Additional requestable equipment</h4>
                            <p class="eqo-sub">Set quantities for this venue. Items listed here are managed by the GSU administrator.</p>
                        </div>
                    </div>
                    @if ($requestableEquipment->isNotEmpty())
                        <div class="eq-catalog-list">
                            @foreach ($requestableEquipment as $equipment)
                                <label class="eq-catalog-row">
                                    <span>{{ $equipment->name }}</span>
                                    <input type="number" class="eqo-qty" data-catalog-quantity data-catalog-id="{{ $equipment->id }}" min="0" max="10000" step="1" value="0" inputmode="numeric" aria-label="Quantity of {{ $equipment->name }}">
                                </label>
                            @endforeach
                        </div>
                    @else
                        <p class="eqo-empty">No additional catalog items are currently available.</p>
                    @endif
                </div>
                <div class="eqo">
                    <div class="eqo-head">
                        <div>
                            <h4 class="eqo-title">Other equipment for this venue</h4>
                            <p class="eqo-sub">Add optional items and quantities for this venue only.</p>
                        </div>
                        <button type="button" class="pk-btn-outline eqo-add" data-venue-add-other>Add item</button>
                    </div>
                    <div class="eqo-list" data-venue-other-list></div>
                    <p class="eqo-empty" data-venue-other-empty>No other equipment added.</p>
                </div>
            </section>
        </template>
    </div>
</div>
