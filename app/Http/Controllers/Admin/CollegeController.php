<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Facility;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollegeController extends Controller
{
    public function index(Request $request)
    {
        $colleges = College::withCount('users')->orderBy('name')->get();
        $colleges->each(function (College $college) {
            $legacyUsers = User::where('role', 'college_staff')
                ->whereNull('college_id')
                ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($college->name))])
                ->count();
            $college->setAttribute('users_count', $college->users_count + $legacyUsers);
        });
        $editingCollege = $request->filled('edit')
            ? College::findOrFail($request->integer('edit'))
            : null;
        $users = User::with('college')
            ->where('role', 'college_staff')
            ->orderBy('college_name')
            ->orderBy('name')
            ->paginate(25, ['*'], 'users_page');
        $activeColleges = College::where('is_active', true)->orderBy('name')->get();

        return view('admin.colleges.index', compact('colleges', 'editingCollege', 'users', 'activeColleges'));
    }

    public function store(Request $request)
    {
        $college = College::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('admin.colleges.index')
            ->with('status', $college->name . ' was added.');
    }

    public function update(Request $request, College $college)
    {
        $oldName = $college->name;
        $college->update($this->validated($request, $college));

        if ($oldName !== $college->name) {
            User::where('role', 'college_staff')
                ->where(function ($query) use ($college, $oldName) {
                    $query->where('college_id', $college->id)
                        ->orWhere(function ($legacy) use ($oldName) {
                            $legacy->whereNull('college_id')
                                ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($oldName))]);
                        });
                })
                ->get()
                ->each(fn (User $user) => $user->update(['college_id' => $college->id, 'college_name' => $college->name]));

            Facility::where(function ($query) use ($college, $oldName) {
                $query->where('college_id', $college->id)
                    ->orWhere('owner_college', $oldName);
            })->get()->each(fn (Facility $facility) => $facility->update([
                'college_id' => $college->id,
                'owner_college' => $college->name,
            ]));

            Signatory::where('college_id', $college->id)
                ->get()
                ->each(fn (Signatory $signatory) => $signatory->update(['unit' => $college->name]));
        }

        return redirect()->route('admin.colleges.index')
            ->with('status', 'College updated. Linked users and facilities now use ' . $college->name . '.');
    }

    public function disable(College $college)
    {
        $college->update(['is_active' => false]);

        return redirect()->route('admin.colleges.index')
            ->with('status', $college->name . ' was disabled. Existing users and records were preserved.');
    }

    public function migrateUsers(Request $request, College $college)
    {
        $validated = $request->validate([
            'target_college_id' => [
                'required',
                'integer',
                Rule::exists('colleges', 'id')->where('is_active', true),
                Rule::notIn([$college->id]),
            ],
        ]);
        $target = College::where('is_active', true)->findOrFail($validated['target_college_id']);

        $users = User::where('role', 'college_staff')
            ->where(function ($query) use ($college) {
                $query->where('college_id', $college->id)
                    ->orWhere(function ($legacy) use ($college) {
                        $legacy->whereNull('college_id')
                            ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($college->name))]);
                    });
            })
            ->get();
        $users->each(fn (User $user) => $user->update([
            'college_id' => $target->id,
            'college_name' => $target->name,
        ]));
        $moved = $users->count();

        return redirect()->route('admin.colleges.index')
            ->with('status', $moved . ' user account(s) moved to ' . $target->name . '.');
    }

    private function validated(Request $request, ?College $college = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('colleges', 'name')->ignore($college?->id)],
            'short_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
