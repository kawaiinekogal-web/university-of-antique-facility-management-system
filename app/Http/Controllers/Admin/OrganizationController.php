<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        $organizations = Organization::orderBy('name')->get();
        $organizations->each(function (Organization $organization) {
            $organization->setAttribute(
                'users_count',
                User::where('role', 'org_staff')
                    ->whereRaw('LOWER(TRIM(organization_name)) = ?', [mb_strtolower(trim($organization->name))])
                    ->count()
            );
        });
        $editingOrganization = $request->filled('edit')
            ? Organization::findOrFail($request->integer('edit'))
            : null;

        return view('admin.organizations.index', compact('organizations', 'editingOrganization'));
    }

    public function store(Request $request)
    {
        $organization = Organization::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('admin.organizations.index')
            ->with('status', $organization->name . ' was added.');
    }

    public function update(Request $request, Organization $organization)
    {
        $oldName = $organization->name;
        $organization->update($this->validated($request, $organization));

        if ($oldName !== $organization->name) {
            User::where('role', 'org_staff')
                ->whereRaw('LOWER(TRIM(organization_name)) = ?', [mb_strtolower(trim($oldName))])
                ->get()
                ->each(fn (User $user) => $user->update(['organization_name' => $organization->name]));

            Signatory::where('organization_id', $organization->id)
                ->get()
                ->each(fn (Signatory $signatory) => $signatory->update(['unit' => $organization->name]));
        }

        return redirect()->route('admin.organizations.index')
            ->with('status', 'Organization updated. Linked staff accounts now use ' . $organization->name . '.');
    }

    public function disable(Organization $organization)
    {
        $organization->update(['is_active' => false]);

        return redirect()->route('admin.organizations.index')
            ->with('status', $organization->name . ' was disabled. Existing users and records were preserved.');
    }

    private function validated(Request $request, ?Organization $organization = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('organizations', 'name')->ignore($organization?->id)],
            'short_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
