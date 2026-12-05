<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;

class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, MustVerifyEmailTrait;

    protected $attributes = [
        'is_active' => true,
        'requires_email_verification' => false,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'last_name',
        'contact_number',
        'email',
        'password',
        'role',
        'college_name',
        'college_id',
        'organization_name',
        'position',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'requires_email_verification' => 'boolean',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function hasVerifiedEmail(): bool
    {
        return ! $this->requires_email_verification || $this->email_verified_at !== null;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isFacilityStaff(): bool
    {
        return $this->role === 'facility_staff';
    }

    /** Full admins and facility staff: everyone who handles facility requests and reservations. */
    public function managesFacilities(): bool
    {
        return $this->isAdmin() || $this->isFacilityStaff();
    }

    public function isMaintenanceStaff(): bool
    {
        return $this->role === 'maintenance_staff';
    }

    public function isCollegeStaff(): bool
    {
        return $this->role === 'college_staff';
    }

    public function isOrgStaff(): bool
    {
        return $this->role === 'org_staff';
    }

    public function isGuest(): bool
    {
        return $this->role === 'guest';
    }

    /**
     * Ids of the college staff accounts in this user's college (including this user).
     * Repair tickets are shared within a college. No college set: only this user.
     */
    public function collegeTeamIds(): array
    {
        if (! $this->isCollegeStaff() || (! $this->college_id && ! $this->college_name)) {
            return [$this->id];
        }

        return static::where('role', 'college_staff')
            ->where(function ($query) {
                if ($this->college_id) {
                    $query->where('college_id', $this->college_id);
                    if ($this->college_name) {
                        $query->orWhere(fn ($nameQuery) => $nameQuery
                            ->whereNull('college_id')
                            ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($this->college_name))]));
                    }
                } else {
                    $query->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($this->college_name))]);
                }
            })
            ->pluck('id')
            ->push($this->id)
            ->unique()
            ->values()
            ->all();
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'requester_id');
    }

    public function maintenanceTickets()
    {
        return $this->hasMany(MaintenanceTicket::class, 'requester_id');
    }

    public function staffAssignments()
    {
        return $this->hasMany(StaffAssignment::class, 'staff_id');
    }

    public function maintenanceLogs()
    {
        return $this->hasMany(MaintenanceLog::class, 'staff_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function college()
    {
        return $this->belongsTo(College::class);
    }
}
