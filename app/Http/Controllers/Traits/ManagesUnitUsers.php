<?php

namespace App\Http\Controllers\Traits;

use App\Rules\PersonName;
use App\Models\User;
use App\Services\AccountDeactivationService;
use App\Services\InitialAccountAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Team accounts for a college (college staff) or an organization (org staff).
 *
 * The unit head manages its subaccounts. College Admins are designated by GSU; organization heads
 * are determined by the original account or head position. New accounts inherit the creator's unit.
 */
trait ManagesUnitUsers
{
    /** Active subaccounts a unit may have besides its primary manager. */
    public const MAX_ADDED_ACCOUNTS = 2;

    private const CONTACT_NUMBER_MESSAGES = [
        'contact_number.regex' => 'Enter an 11-digit contact number in the format 09xx-xxx-xxxx.',
    ];

    /** Role given to new accounts, e.g. 'college_staff'. */
    abstract protected function unitRole(): string;

    /** Route/view prefix, e.g. 'college' or 'org'. */
    abstract protected function unitPrefix(): string;

    /** Position that makes someone head of the unit, e.g. 'Dean' or 'Governor'. */
    abstract protected function headTitle(): string;

    /** Limits a users query to the signed-in user's college / organization. */
    abstract protected function scopeToUnit(Builder $query): Builder;

    /** College / organization fields copied from the signed-in user onto new accounts. */
    abstract protected function unitAttributes(): array;

    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255', new PersonName];
    }

    public function index()
    {
        $users = $this->unitUsers()->orderBy('name')->get();
        $primaryId = $this->primaryId();
        $canManage = $this->isHead(auth()->user());
        $headIds = $users->filter(fn ($u) => $this->isHead($u, $primaryId))->pluck('id')->all();
        $headTitle = $this->headTitle();
        $seatsLeft = $this->seatsLeft();
        $maxAccounts = self::MAX_ADDED_ACCOUNTS;

        return view($this->unitPrefix() . '.users.index', compact('users', 'primaryId', 'canManage', 'headIds', 'headTitle', 'seatsLeft', 'maxAccounts'));
    }

    public function create()
    {
        abort_unless($this->isHead(auth()->user()), 403);
        if ($this->seatsLeft() === 0) {
            return $this->limitReached();
        }

        return view($this->unitPrefix() . '.users.create', [
            'editUser' => null,
            'canManage' => true,
            'canEditPosition' => true,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->isHead(auth()->user()), 403);

        $data = $request->validate([
            'name'     => $this->nameRules(),
            'last_name' => ['required', 'string', 'max:120', new PersonName],
            'contact_number' => ['nullable', 'string', 'regex:/^\d{4}-?\d{3}-?\d{4}$/'],
            'position' => $this->positionRules(),
            'email'    => 'required|email|max:255|unique:users,email',
        ], self::CONTACT_NUMBER_MESSAGES);

        if ($this->seatsLeft() === 0) {
            return $this->limitReached();
        }

        $user = User::create([
            'name'     => $data['name'],
            'last_name' => $data['last_name'],
            'contact_number' => $data['contact_number'] ?? null,
            'position' => $data['position'],
            'email'    => $data['email'],
            'password' => Hash::make(Str::random(48)),
            'role'     => $this->unitRole(),
        ] + $this->unitAttributes());

        app(InitialAccountAccessService::class)->sendSetupLinks($user);

        return redirect()->route($this->unitPrefix() . '.users.index')
            ->with('status', 'Account created for ' . $data['name'] . '. Email verification and password setup links were sent to ' . $user->email . '.');
    }

    public function edit(User $user)
    {
        $user = $this->findInUnit($user);
        $canManage = $this->isHead(auth()->user());
        $canEditPosition = $this->canEditPosition(auth()->user(), $user);
        abort_unless($canManage || $user->id === auth()->id(), 403);

        return view($this->unitPrefix() . '.users.create', [
            'editUser' => $user,
            'canManage' => $canManage,
            'canEditPosition' => $canEditPosition,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $user = $this->findInUnit($user);
        $canManage = $this->isHead(auth()->user());
        $canEditPosition = $this->canEditPosition(auth()->user(), $user);
        abort_unless($canManage || $user->id === auth()->id(), 403);

        $data = $request->validate([
            'name'     => $this->nameRules(),
            'last_name' => ['required', 'string', 'max:120', new PersonName],
            'contact_number' => ['nullable', 'string', 'regex:/^\d{4}-?\d{3}-?\d{4}$/'],
            'position' => $this->unitPrefix() === 'college' && $canManage && $user->id === auth()->id()
                ? ['prohibited']
                : $this->positionRules($canEditPosition),
            'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)->max(94)->mixedCase()->symbols()],
        ], self::CONTACT_NUMBER_MESSAGES);

        $user->name  = $data['name'];
        $user->last_name = $data['last_name'];
        $user->contact_number = $data['contact_number'] ?? null;
        $emailChanged = $user->email !== $data['email'];
        $user->email = $data['email'];
        if ($canEditPosition) {
            $user->position = $data['position']; // only the head changes positions (and appoints heads)
        }
        if (!empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        if ($emailChanged) {
            $user->requires_email_verification = true;
            $user->email_verified_at = null;
        }
        $user->save();
        $passwordChanged = ! empty($data['password']);
        if ($passwordChanged) {
            app(InitialAccountAccessService::class)->sendPasswordResetLink($user);
        }
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route($this->unitPrefix() . '.users.index')
            ->with('status', $emailChanged
                ? 'Email and account details updated. A verification link was sent to ' . $user->email . ($passwordChanged ? ' and a password reset link was emailed.' : '.')
                : ($passwordChanged
                    ? 'Account updated and a password reset link was sent to ' . $user->email . '.'
                    : ($user->id === auth()->id() ? 'Your account was updated.' : 'Account updated for ' . $user->name . '.')));
    }

    public function deactivate(User $user)
    {
        $user = $this->findInUnit($user);
        abort_unless($this->isHead(auth()->user()), 403);

        $back = redirect()->route($this->unitPrefix() . '.users.index');

        if ($user->id === auth()->id()) {
            return $back->with('error', "You can't deactivate your own account.");
        }
        if ($user->id === $this->primaryId()) {
            return $back->with('error', "The original {$this->headTitle()} account can't be deactivated here. Ask the GSU admin.");
        }

        $name = $user->name;
        $result = app(AccountDeactivationService::class)->deactivate($user);
        if ($result['already_deactivated']) {
            return $back->with('status', 'Account is already deactivated for ' . $name . '.');
        }

        return $back->with(
            'status',
            'Account deactivated for ' . $name . '. '
            . $result['requests'] . ' upcoming request(s) and ' . $result['bookings']
            . ' upcoming booking(s) cancelled; all records were preserved.'
        );
    }

    public function activate(User $user)
    {
        $user = $this->findInUnit($user);
        abort_unless($this->isHead(auth()->user()), 403);

        $back = redirect()->route($this->unitPrefix() . '.users.index');
        if ($user->is_active) {
            return $back->with('status', 'Account is already active for ' . $user->name . '.');
        }
        // The original head account never takes a slot; everyone else does
        if ($user->id !== $this->primaryId() && $this->seatsLeft() === 0) {
            return $this->limitReached();
        }

        $user->is_active = true;
        $user->save();

        return $back->with('status', 'Account activated for ' . $user->name . '. Requests cancelled at deactivation stay cancelled.');
    }

    /** Accounts in the signed-in user's college / organization. */
    protected function unitUsers(): Builder
    {
        return $this->scopeToUnit(User::where('role', $this->unitRole()));
    }

    /** How many more accounts the head can add; deactivated accounts free their slot. */
    protected function seatsLeft(): int
    {
        $primaryId = $this->primaryId();
        $added = $this->unitUsers()->where('is_active', true)
            ->when($primaryId, fn ($q) => $q->whereKeyNot($primaryId))
            ->count();

        return max(0, self::MAX_ADDED_ACCOUNTS - $added);
    }

    protected function limitReached()
    {
        return redirect()->route($this->unitPrefix() . '.users.index')
            ->with('error', 'Your ' . ($this->unitPrefix() === 'college' ? 'college' : 'organization')
                . ' already has the maximum of ' . self::MAX_ADDED_ACCOUNTS
                . ' added accounts. Deactivate one to add someone else.');
    }

    /** The account that handled the unit first. */
    protected function primaryId(): ?int
    {
        return $this->unitUsers()->min('id');
    }

    protected function isHead(User $user, ?int $primaryId = null): bool
    {
        return $user->id === ($primaryId ?? $this->primaryId())
            || strcasecmp(trim((string) $user->position), $this->headTitle()) === 0;
    }

    protected function canEditPosition(User $actor, User $target): bool
    {
        return $this->isHead($actor)
            && ($this->unitPrefix() !== 'college' || $actor->id !== $target->id);
    }

    protected function positionRules(bool $required = true): array
    {
        $rules = [$required ? 'required' : 'nullable', 'string', 'max:120'];

        if ($this->unitPrefix() === 'college') {
            $rules[] = function ($attribute, $value, $fail) {
                if (strcasecmp(trim((string) $value), $this->headTitle()) === 0) {
                    $fail('Only a GSU administrator can appoint the College Admin.');
                }
            };
        }

        return $rules;
    }

    /** 404 for accounts outside the signed-in user's college / organization. */
    protected function findInUnit(User $user): User
    {
        return $this->unitUsers()->whereKey($user->id)->firstOrFail();
    }
}
