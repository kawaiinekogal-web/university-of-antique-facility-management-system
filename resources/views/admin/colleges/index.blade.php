@extends('layouts.admin')

@section('admin-content')
@include('layouts.partials.page-kit')

<div class="pk-page">
    <section class="pk-hero" style="--pk-img: url('{{ asset('img/facilities/busalian-hall.jpg') }}')">
        <div>
            <p class="pk-eyebrow">Administration</p>
            <h1>Colleges</h1>
            <p class="pk-hero-sub">Maintain the active college list and keep staff accounts linked when college names change.</p>
        </div>
    </section>

    <section class="pk-card u-p-20" aria-labelledby="college-form-title">
        <h2 id="college-form-title">{{ $editingCollege ? 'Edit college' : 'Add college' }}</h2>
        <form method="POST" action="{{ $editingCollege ? route('admin.colleges.update', $editingCollege) : route('admin.colleges.store') }}" class="pk-form-grid">
            @csrf
            @if ($editingCollege) @method('PUT') @endif
            <label class="pk-field">
                <span class="pk-label">College name <span class="pk-req">*</span></span>
                <input class="pk-input" name="name" required maxlength="255" value="{{ old('name', $editingCollege?->name) }}" autocomplete="organization">
                @error('name')<span class="pk-error">{{ $message }}</span>@enderror
            </label>
            <label class="pk-field">
                <span class="pk-label">Short name</span>
                <input class="pk-input" name="short_name" maxlength="255" value="{{ old('short_name', $editingCollege?->short_name) }}">
            </label>
            <label class="pk-field" style="grid-column: 1 / -1">
                <span class="pk-label">Description</span>
                <textarea class="pk-input" name="description" rows="2" maxlength="2000">{{ old('description', $editingCollege?->description) }}</textarea>
            </label>
            <div class="u-row-8">
                <button class="pk-btn" type="submit">{{ $editingCollege ? 'Save college' : 'Add college' }}</button>
                @if ($editingCollege)<a class="pk-btn-outline" href="{{ route('admin.colleges.index') }}">Cancel</a>@endif
            </div>
        </form>
    </section>

    <div class="pk-section-head">
        <h2 class="pk-section-title">College list</h2>
        <span class="pk-section-meta">{{ $colleges->count() }} colleges</span>
    </div>
    <div class="pk-table-wrap">
        <table class="pk-table">
            <thead><tr><th>College</th><th>Short name</th><th>Users</th><th>Status</th><th>Manage</th></tr></thead>
            <tbody>
                @forelse ($colleges as $college)
                    <tr>
                        <td><strong>{{ $college->name }}</strong></td>
                        <td>{{ $college->short_name ?: '—' }}</td>
                        <td>{{ $college->users_count }}</td>
                        <td>{{ $college->is_active ? 'Active' : 'Disabled' }}</td>
                        <td>
                            <details class="college-manage">
                                <summary class="pk-btn-outline">Manage</summary>
                                <div class="college-manage-popout">
                                    <a class="pk-btn-outline" href="{{ route('admin.colleges.index', ['edit' => $college->id]) }}">Edit</a>
                                    @if ($college->is_active)
                                        <form method="POST" action="{{ route('admin.colleges.disable', $college) }}" data-confirm="Disable {{ $college->name }}? Existing users and records will be preserved." data-confirm-title="Disable college?" data-confirm-action="Disable college" data-confirm-tone="danger">
                                            @csrf @method('PATCH')
                                            <button class="college-trash" type="submit" aria-label="Disable {{ $college->name }}" title="Disable college">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($college->is_active && $activeColleges->where('id', '!=', $college->id)->isNotEmpty())
                                        <form method="POST" action="{{ route('admin.colleges.migrate-users', $college) }}" class="college-migrate">
                                            @csrf
                                            <label class="pk-label" for="target-college-{{ $college->id }}">Move all users to</label>
                                            <select class="pk-input" name="target_college_id" id="target-college-{{ $college->id }}" required>
                                                <option value="">Choose a college</option>
                                                @foreach ($activeColleges->where('id', '!=', $college->id) as $target)
                                                    <option value="{{ $target->id }}">{{ $target->name }}</option>
                                                @endforeach
                                            </select>
                                            <button class="pk-btn-outline" type="submit">Move users</button>
                                        </form>
                                    @endif
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No colleges have been added.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pk-section-head">
        <h2 class="pk-section-title">College users</h2>
        <span class="pk-section-meta">{{ $users->total() }} accounts</span>
    </div>
    <div class="pk-table-wrap">
        <table class="pk-table">
            <thead><tr><th>User</th><th>Email</th><th>College</th><th>Account</th><th></th></tr></thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>{{ $user->name }} {{ $user->last_name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->college?->name ?? $user->college_name ?? 'Not assigned' }}</td>
                        <td>{{ $user->is_active ? 'Active' : 'Disabled' }}</td>
                        <td><a class="pk-btn-outline" href="{{ route('admin.users.edit', $user) }}">Manage user</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No college staff accounts found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</div>

<style>
    .college-manage { position: relative; }
    .college-manage > summary { display: inline-flex; cursor: pointer; list-style: none; }
    .college-manage > summary::-webkit-details-marker { display: none; }
    .college-manage-popout { position: absolute; z-index: 20; right: 0; display: grid; gap: 10px; min-width: 220px; padding: 14px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; box-shadow: 0 12px 30px #0f172a20; }
    .college-manage-popout form { margin: 0; }
    .college-migrate { display: grid; gap: 8px; padding-top: 10px; border-top: 1px solid #e5e7eb; }
    .college-trash { display: inline-grid; place-items: center; width: 34px; height: 34px; padding: 7px; color: #b91c1c; border: 1px solid #fecaca; border-radius: 8px; background: #fff; cursor: pointer; }
    .college-trash svg { width: 16px; height: 16px; }
</style>
@endsection
