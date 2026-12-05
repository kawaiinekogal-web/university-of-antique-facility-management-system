<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaintenanceTicket extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_code',
        'facility_id',
        'facility_other',
        'requester_id',
        'booking_id',
        'request_method',
        'subject',
        'status',
        'issue_description',
        'admin_remarks',
        'failure_reason',
        'resolution_action',
        'replacement_recommendation',
        'requested_at',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function messages()
    {
        return $this->hasMany(MaintenanceTicketMessage::class)->orderBy('id');
    }

    /** A repair ticket is closed only after the requester confirms it is resolved. */
    public function isClosed(): bool
    {
        return in_array($this->status, ['success', 'failed', 'completed', 'rejected'], true);
    }

    public function staffAssignments()
    {
        return $this->hasMany(StaffAssignment::class);
    }

    public function maintenanceLogs()
    {
        return $this->hasMany(MaintenanceLog::class);
    }
} 
 