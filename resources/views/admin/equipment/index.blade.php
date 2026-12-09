@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">Administration</p>
            <h1>Requestable equipment</h1>
            <p class="pk-hero-sub">Manage optional equipment choices shown in facility request forms. This catalog does not track inventory.</p>
        </div>
    </section>

    @if (session('status'))
        <p class="pk-card u-p-16" role="status">{{ session('status') }}</p>
    @endif

    <section class="pk-card u-p-20" aria-labelledby="equipment-form-title">
        <h2 id="equipment-form-title">{{ $editingEquipment ? 'Edit catalog item' : 'Add catalog item' }}</h2>
        <form method="POST" action="{{ $editingEquipment ? route('admin.equipment.update', $editingEquipment) : route('admin.equipment.store') }}" class="pk-form-grid">
            @csrf
            @if ($editingEquipment) @method('PUT') @endif
            <label class="pk-field">
                <span class="pk-label">Equipment name <span class="pk-req">*</span></span>
                <input class="pk-input" name="name" required maxlength="255" value="{{ old('name', $editingEquipment?->name) }}" autocomplete="off">
                @error('name')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <label class="pk-field">
                <span class="pk-label">Category</span>
                <input class="pk-input" name="category" maxlength="255" value="{{ old('category', $editingEquipment?->category) }}" placeholder="Optional">
                @error('category')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <div style="grid-column: 1 / -1; display: grid; gap: 8px">
                <input type="hidden" name="is_requestable" value="0">
                <label style="display: flex; align-items: center; gap: 8px">
                    <input type="checkbox" name="is_requestable" value="1" @checked(old('is_requestable', $editingEquipment?->is_requestable ?? true))>
                    <span>Show as an option in facility request forms</span>
                </label>
                @if ($editingEquipment)
                    <input type="hidden" name="is_active" value="0">
                    <label style="display: flex; align-items: center; gap: 8px">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingEquipment->is_active))>
                        <span>Active</span>
                    </label>
                @endif
            </div>
            <div class="u-row-8">
                <button class="pk-btn" type="submit">{{ $editingEquipment ? 'Save changes' : 'Add item' }}</button>
                @if ($editingEquipment)<a class="pk-btn-outline" href="{{ route('admin.equipment.index') }}">Cancel</a>@endif
            </div>
        </form>
    </section>

    <div class="pk-section-head">
        <h2 class="pk-section-title">Equipment options</h2>
        <span class="pk-section-meta">{{ $equipment->count() }} items</span>
    </div>
    <div class="pk-table-wrap">
        <table class="pk-table">
            <thead><tr><th>Equipment</th><th>Category</th><th>Request form option</th><th>Status</th><th>Manage</th></tr></thead>
            <tbody>
                @forelse ($equipment as $item)
                    <tr>
                        <td><strong>{{ $item->name }}</strong></td>
                        <td>{{ $item->category ?: '—' }}</td>
                        <td>{{ $item->is_requestable ? 'Shown' : 'Not shown' }}</td>
                        <td>{{ $item->is_active ? 'Active' : 'Disabled' }}</td>
                        <td><a class="pk-btn-outline" href="{{ route('admin.equipment.index', ['edit' => $item->id]) }}">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No equipment items have been added.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
