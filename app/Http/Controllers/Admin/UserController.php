<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Jobs\SendInitialAccountAccessLinks;
use App\Models\Booking;
use App\Models\College;
use App\Models\FormSubmission;
use App\Models\MaintenanceTicket;
use App\Models\Organization;
use App\Models\User;
use App\Rules\PersonName;
use App\Services\AccountDeactivationService;
use App\Services\InitialAccountAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /** Holds every walk-in guest request; this system account must remain active. */
    private const SYSTEM_EMAIL = 'walk-in-guest@ua-fms.local';

    /** Admin-team roles; college, org and guest accounts are not limited. */
    private const TEAM_ROLES = ['admin', 'facility_staff', 'maintenance_staff'];

    /** Active admin-team accounts allowed besides the original admin account. */
    public const MAX_ADDED_STAFF = 5;

    private const COLLEGE_ADMIN_TITLE = 'College Admin';

    public function index()
    {
        $users = User::orderBy('name')->paginate(20);

        // Show what remains attached to the account when it is deactivated.
        $ids = $users->pluck('id');
        $count = fn ($model) => $model::whereIn('requester_id', $ids)->selectRaw('requester_id, count(*) as n')->groupBy('requester_id')->pluck('n', 'requester_id');
        $bookings = $count(Booking::class);
        $requests = $count(FormSubmission::class);
        $tickets  = $count(MaintenanceTicket::class);
        $history = $ids->mapWithKeys(fn ($id) => [$id => [
            'bookings' => (int) ($bookings[$id] ?? 0),
            'requests' => (int) ($requests[$id] ?? 0),
            'tickets'  => (int) ($tickets[$id] ?? 0),
        ]]);

        $adminTeam = User::whereIn('role', ['admin', 'facility_staff', 'maintenance_staff'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('admin.users.index', compact('users', 'history', 'adminTeam') + [
            'systemEmail' => self::SYSTEM_EMAIL,
            'staffSeatsLeft' => $this->staffSeatsLeft(),
            'maxStaff' => self::MAX_ADDED_STAFF,
        ]);
    }

    public function create()
    {
        return view('admin.users.create', [
            'editUser' => null,
            'colleges' => College::where('is_active', true)->orderBy('name')->get(),
            'organizations' => Organization::where('is_active', true)->orderBy('name')->get(),
            'legacyOrganization' => false,
        ]);
    }

    public function store(StoreUserRequest $request)
    {
        $validated = $request->validated();
        $validated['role'] = $this->resolveRole($validated);

        if (in_array($validated['role'], self::TEAM_ROLES, true) && $this->staffSeatsLeft() === 0) {
            return $this->staffLimitReached();
        }

        $college = $validated['role'] === 'college_staff' ? $this->resolveCollege($validated) : null;
        $data = [
            'name'     => $validated['name'],
            'last_name' => $validated['last_name'],
            'contact_number' => $validated['contact_number'] ?? null,
            'email'    => $validated['email'],
            'password' => Hash::make(\Illuminate\Support\Str::random(48)),
            'role'     => $validated['role'],
        ];

        if (in_array($validated['role'], ['admin', 'facility_staff', 'maintenance_staff', 'college_staff', 'org_staff'], true)) {
            $data['position'] = $validated['position'] ?? null;
        }

        if ($validated['role'] === 'college_staff') {
            $data['college_id'] = $college->id;
            $data['college_name'] = $college->name;
        }

        if ($validated['role'] === 'org_staff') {
            $data['organization_name'] = Organization::where('is_active', true)
                ->findOrFail($validated['organization_id'])
                ->name;
        }

        if ($validated['role'] === 'guest') {
            $data['organization_name'] = $validated['organization_name'];
        }

        $user = DB::transaction(function () use ($validated, $college, $data) {
            if ($college && $this->isCollegeAdminPosition($validated['position'] ?? null)) {
                $lockedCollege = College::whereKey($college->id)->lockForUpdate()->firstOrFail();
                $this->assertCollegeAdminAvailable($lockedCollege);
            }

            return User::create($data);
        });
        SendInitialAccountAccessLinks::dispatchAfterResponse($user->id);

        return redirect()->route('admin.users.index')
            ->with('status', $user->role === 'guest'
                ? 'User account created successfully.'
                : 'User account created. Email verification and password setup links were sent to ' . $user->email . '.');
    }

    public function edit(User $user)
    {
        $colleges = College::where('is_active', true)
            ->when($user->college_id, fn ($query) => $query->orWhere('id', $user->college_id))
            ->orderBy('name')
            ->get();
        $organizations = Organization::where('is_active', true)->orderBy('name')->get();
        $legacyOrganization = $user->role === 'org_staff'
            && ! $organizations->contains(fn (Organization $organization) => mb_strtolower(trim($organization->name)) === mb_strtolower(trim((string) $user->organization_name)));

        return view('admin.users.create', compact('user', 'colleges', 'organizations', 'legacyOrganization') + ['editUser' => $user]);
    }

    public function update(Request $request, User $user)
    {
        $isSelf = $user->id === auth()->id();

        $validated = $request->validate([
            'name'              => ['required', 'string', 'max:255', new PersonName],
            'last_name'         => ['required', 'string', 'max:120', new PersonName],
            'contact_number'    => ['nullable', 'string', 'regex:/^\d{4}-?\d{3}-?\d{4}$/'],
            'email'             => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'          => ['nullable', 'string', 'confirmed', Password::min(8)->max(94)->mixedCase()->symbols()],
            // You can't take away your own admin access (you'd be locked out of this page)
            'role'              => $isSelf ? 'required|in:admin' : 'required|in:admin,college_staff,org_staff,guest',
            'college_id'        => [
                Rule::requiredIf(($request->input('role') === 'college_staff') && ! $request->filled('college_name')),
                'nullable',
                'integer',
                Rule::exists('colleges', 'id')->where('is_active', true),
            ],
            'college_name'      => [
                Rule::requiredIf(($request->input('role') === 'college_staff') && ! $request->filled('college_id')),
                'nullable',
                'string',
                'max:255',
            ],
            'organization_id'   => [
                Rule::requiredIf($request->input('role') === 'org_staff'),
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    if ($value === 'legacy'
                        && $user->role === 'org_staff'
                        && trim((string) $user->organization_name) !== '') {
                        return;
                    }

                    $organizationId = filter_var($value, FILTER_VALIDATE_INT);
                    if ($organizationId === false
                        || ! Organization::where('is_active', true)->whereKey($organizationId)->exists()) {
                        $fail('Choose an active organization.');
                    }
                },
            ],
            'organization_name' => 'nullable|required_if:role,guest|string|max:255',
            'position'          => 'nullable|string|max:120',
            'admin_access'      => 'nullable|in:full,facility_staff,maintenance_staff',
        ], [
            'contact_number.regex' => 'Enter an 11-digit contact number in the format 09xx-xxx-xxxx.',
            'role.in'              => $isSelf ? 'You can\'t change the role of your own account.' : 'Choose a valid role.',
            'college_name.required_if'      => 'Enter the college name. College staff requests are filed under it.',
            'organization_id.required' => 'Choose an existing organization for this account.',
            'organization_name.required_if' => 'Enter the external organization name.',
        ]);

        // Your own account stays a full admin (you'd be locked out of this page)
        if (! $isSelf) {
            $validated['role'] = $this->resolveRole($validated);
        }

        // Moving an active college/org/guest account onto the admin team takes a staff slot
        $joinsTeam = $user->is_active
            && ! in_array($user->role, self::TEAM_ROLES, true)
            && in_array($validated['role'], self::TEAM_ROLES, true);
        if ($joinsTeam && $this->staffSeatsLeft() === 0) {
            return $this->staffLimitReached();
        }

        $emailChanged = $user->email !== $validated['email'];
        $passwordChanged = ! empty($validated['password']);
        $college = $validated['role'] === 'college_staff' ? $this->resolveCollege($validated) : null;
        $organizationName = $validated['role'] === 'org_staff'
            ? ($validated['organization_id'] === 'legacy'
                ? $user->organization_name
                : Organization::where('is_active', true)->findOrFail($validated['organization_id'])->name)
            : ($validated['role'] === 'guest' ? ($validated['organization_name'] ?? null) : null);
        $needsVerification = $validated['role'] !== 'guest'
            && ($emailChanged || $user->role === 'guest');

        DB::transaction(function () use ($user, $validated, $college, $organizationName, $emailChanged, $passwordChanged, $needsVerification) {
            if ($college && $this->isCollegeAdminPosition($validated['position'] ?? null)) {
                $lockedCollege = College::whereKey($college->id)->lockForUpdate()->firstOrFail();
                $this->assertCollegeAdminAvailable($lockedCollege, $user->id);
            }

            $user->name           = $validated['name'];
            $user->last_name      = $validated['last_name'];
            $user->contact_number = $validated['contact_number'] ?? null;
            $user->email          = $validated['email'];
            if ($passwordChanged) {
                $user->password = Hash::make($validated['password']);
            }

            if (in_array($validated['role'], ['admin', 'facility_staff', 'maintenance_staff', 'college_staff', 'org_staff'], true)) {
                $user->position = $validated['position'] ?? null;
            } else {
                $user->position = null;
            }
            $user->role              = $validated['role'];
            $user->college_id        = $college?->id;
            $user->college_name      = $college?->name;
            $user->organization_name = $organizationName;
            if ($emailChanged || $needsVerification) {
                $user->requires_email_verification = $user->role !== 'guest';
                $user->email_verified_at = null;
            }
            $user->save();
        });
        if ($passwordChanged) {
            app(InitialAccountAccessService::class)->sendPasswordResetLink($user);
        }
        if ($needsVerification) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('admin.users.index')
            ->with('status', $needsVerification
                ? 'Account updated. A new verification link was sent to ' . $user->email . ($passwordChanged ? ' and a password reset link was emailed.' : '.')
                : ($passwordChanged
                    ? 'Account updated and a password reset link was sent to ' . $user->email . '.'
                    : 'Account updated for ' . $user->name . '.'));
    }

    /** How many more admin-team accounts can be added; deactivated accounts free their slot. */
    private function staffSeatsLeft(): int
    {
        $originalAdminId = User::where('role', 'admin')->min('id');
        $added = User::whereIn('role', self::TEAM_ROLES)->where('is_active', true)
            ->when($originalAdminId, fn ($q) => $q->whereKeyNot($originalAdminId))
            ->count();

        return max(0, self::MAX_ADDED_STAFF - $added);
    }

    private function staffLimitReached()
    {
        return back()->withInput()->withErrors([
            'role' => 'The admin team already has the maximum of ' . self::MAX_ADDED_STAFF
                . ' staff accounts. Deactivate one to add someone else. College, organization and guest accounts are not limited.',
        ]);
    }

    /** Facilities and Repair & Maintenance are access levels under Admin: the form sends role=admin plus admin_access. */
    private function resolveRole(array $validated): string
    {
        $access = $validated['admin_access'] ?? null;

        return $validated['role'] === 'admin' && in_array($access, ['facility_staff', 'maintenance_staff'], true)
            ? $access
            : $validated['role'];
    }

    private function resolveCollege(array $validated): College
    {
        if (! empty($validated['college_id'])) {
            return College::where('is_active', true)->findOrFail($validated['college_id']);
        }

        $name = trim((string) ($validated['college_name'] ?? ''));
        $college = College::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->first();
        if ($college && ! $college->is_active) {
            abort(422, 'This college is disabled. Choose an active college.');
        }

        return $college ?? College::create(['name' => $name, 'short_name' => $name, 'is_active' => true]);
    }

    private function isCollegeAdminPosition(?string $position): bool
    {
        return strcasecmp(trim((string) $position), self::COLLEGE_ADMIN_TITLE) === 0;
    }

    private function assertCollegeAdminAvailable(College $college, ?int $exceptUserId = null): void
    {
        $exists = User::query()
            ->where('role', 'college_staff')
            ->whereRaw('LOWER(TRIM(position)) = ?', [mb_strtolower(self::COLLEGE_ADMIN_TITLE)])
            ->where(function ($query) use ($college) {
                $query->where('college_id', $college->id)
                    ->orWhere(function ($legacy) use ($college) {
                        $legacy->whereNull('college_id')
                            ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($college->name))]);
                    });
            })
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'position' => 'This college already has a College Admin. Edit or reassign that account first.',
            ]);
        }
    }

    public function deactivate(User $user)
    {
        $back = redirect()->route('admin.users.index');

        if ($user->id === auth()->id()) {
            return $back->with('error', 'You can\'t deactivate your own account.');
        }
        if ($user->email === self::SYSTEM_EMAIL) {
            return $back->with('error', 'The walk-in guest system account must remain active. It holds all walk-in guest requests.');
        }

        $result = app(AccountDeactivationService::class)->deactivate($user);

        if ($result['already_deactivated']) {
            return $back->with('status', 'Account is already deactivated for ' . $user->name . '.');
        }

        return $back->with(
            'status',
            'Account deactivated for ' . $user->name . '. '
            . $result['requests'] . ' upcoming request(s) and ' . $result['bookings']
            . ' upcoming booking(s) cancelled; all records were preserved.'
        );
    }
}
