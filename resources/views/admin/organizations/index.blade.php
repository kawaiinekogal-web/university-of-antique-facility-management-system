@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">Administration</p>
            <h1>Organizations</h1>
            <p class="pk-hero-sub">Maintain organizations used when assigning signatories. Organization records do not own facilities.</p>
        </div>
    </section>

    @if (session('status'))
        <p class="pk-card u-p-16" role="status">{{ session('status') }}</p>
    @endif

    <section class="pk-card u-p-20" aria-labelledby="organization-form-title">
        <h2 id="organization-form-title">{{ $editingOrganization ? 'Edit organization' : 'Add organization' }}</h2>
        <form method="POST" action="{{ $editingOrganization ? route('admin.organizations.update', $editingOrganization) : route('admin.organizations.store') }}" class="pk-form-grid">
            @csrf
            @if ($editingOrganization) @method('PUT') @endif
            <label class="pk-field">
                <span class="pk-label">Organization name <span class="pk-req">*</span></span>
                <input class="pk-input" name="name" required maxlength="255" value="{{ old('name', $editingOrganization?->name) }}" autocomplete="organization">
                @error('name')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <label class="pk-field">
                <span class="pk-label">Short name</span>
                <input class="pk-input" name="short_name" maxlength="255" value="{{ old('short_name', $editingOrganization?->short_name) }}">
                @error('short_name')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <label class="pk-field" style="grid-column: 1 / -1">
                <span class="pk-label">Description</span>
                <textarea class="pk-input" name="description" rows="2" maxlength="2000">{{ old('description', $editingOrganization?->description) }}</textarea>
                @error('description')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <div class="u-row-8">
                <button class="pk-btn" type="submit">{{ $editingOrganization ? 'Save organization' : 'Add organization' }}</button>
                @if ($editingOrganization)<a class="pk-btn-outline" href="{{ route('admin.organizations.index') }}">Cancel</a>@endif
            </div>
        </form>
    </section>

    <div class="pk-section-head">
        <h2 class="pk-section-title">Organization list</h2>
        <span class="pk-section-meta">{{ $organizations->count() }} organizations</span>
    </div>
    <div class="pk-table-wrap">
        <table class="pk-table">
            <thead><tr><th>Organization</th><th>Short name</th><th>Matching staff accounts</th><th>Status</th><th>Manage</th></tr></thead>
            <tbody>
                @forelse ($organizations as $organization)
                    <tr>
                        <td><strong>{{ $organization->name }}</strong></td>
                        <td>{{ $organization->short_name ?: '—' }}</td>
                        <td>{{ $organization->users_count }}</td>
                        <td>{{ $organization->is_active ? 'Active' : 'Disabled' }}</td>
                        <td>
                            <details class="organization-manage">
                                <summary class="pk-btn-outline">Manage</summary>
                                <div class="organization-manage-popout">
                                    <a class="pk-btn-outline" href="{{ route('admin.organizations.index', ['edit' => $organization->id]) }}">Edit</a>
                                    @if ($organization->is_active)
                                        <form method="POST" action="{{ route('admin.organizations.disable', $organization) }}" data-confirm="Disable {{ $organization->name }}? Existing users and records will be preserved." data-confirm-title="Disable organization?" data-confirm-action="Disable organization" data-confirm-tone="danger">
                                            @csrf @method('PATCH')
                                            <button class="organization-disable" type="submit">Disable</button>
                                        </form>
                                    @endif
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No organizations have been added.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<style>
    .organization-manage { position: relative; }
    .organization-manage > summary { display: inline-flex; cursor: pointer; list-style: none; }
    .organization-manage > summary::-webkit-details-marker { display: none; }
    .organization-manage-popout { position: absolute; z-index: 20; right: 0; display: grid; gap: 10px; min-width: 180px; padding: 14px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; box-shadow: 0 12px 30px #0f172a20; }
    .organization-manage-popout form { margin: 0; }
    .organization-disable { padding: 7px 10px; color: #b91c1c; border: 1px solid #fecaca; border-radius: 8px; background: #fff; cursor: pointer; }
</style>
@endsection
