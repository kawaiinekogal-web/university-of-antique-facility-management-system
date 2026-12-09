<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        protected NotificationService $notifications
    ) {}

    public function hasOverlap(int $facilityId, Carbon $startTime, Carbon $endTime): bool
    {
        return Booking::whereHas('facilities', fn ($query) => $query->where('facility_id', $facilityId))
            ->whereIn('status', ['reserved', 'rescheduled', 'booked'])
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->exists();
    }

    public function createFromSubmission(FormSubmission $submission): Booking|string
    {
        $payload = $submission->payload ?? null;
        if (!$payload) {
            return 'Submission payload is missing.';
        }

        $usesDailySchedules = array_key_exists('daily_schedules', $payload);
        $dateActivity = $payload['date_activity'] ?? null;
        $timeRange    = $payload['time_range'] ?? null;

        if (! $dateActivity) {
            return 'Incomplete date/time or facility information in the submission.';
        }

        // The 30-day notice rule was checked when the request was submitted (StoreFacilitiesUtilizationRequest);
        // re-checking it against "today" would block every request reviewed a day or more later. At approval,
        // only refuse requests whose notice from the submission date fell short, or whose date has already passed.
        $activityDay = Carbon::parse($dateActivity)->startOfDay();
        if ($activityDay->lt(now()->startOfDay())) {
            return 'Date of activity has already passed.';
        }
        $submittedOn = ($submission->created_at ?? now())->copy()->startOfDay();
        if ($activityDay->lt($submittedOn->copy()->addDays(30))) {
            return 'Date of activity was less than 30 days after the request was submitted.';
        }

        $lastDay = !empty($payload['date_end']) ? $payload['date_end'] : $dateActivity;
        $startDay = Carbon::parse($dateActivity)->startOfDay();
        $endDay = Carbon::parse($lastDay)->startOfDay();
        if ($endDay->lt($startDay)) {
            return 'The end date of the event is before its start date.';
        }
        if ($startDay->diffInDays($endDay) > 13) {
            return 'Events can span at most 14 days.';
        }

        $slots = [];
        $facilityIds = [];
        if ($usesDailySchedules) {
            $dailySchedules = $payload['daily_schedules'];
            $expectedDays = (int) $startDay->diffInDays($endDay) + 1;
            if (! is_array($dailySchedules) || count($dailySchedules) !== $expectedDays) {
                return 'The submission is missing a schedule for one or more event days.';
            }

            $day = $startDay->copy();
            foreach (array_values($dailySchedules) as $schedule) {
                if (! is_array($schedule)
                    || ($schedule['date'] ?? null) !== $day->toDateString()
                    || ! is_array($schedule['time_range'] ?? null)
                    || empty($schedule['time_range']['start'])
                    || empty($schedule['time_range']['end'])
                    || ! is_string($schedule['time_range']['start'])
                    || ! Carbon::hasFormat($schedule['time_range']['start'], 'H:i')
                    || ! is_string($schedule['time_range']['end'])
                    || ! Carbon::hasFormat($schedule['time_range']['end'], 'H:i')
                    || ! is_array($schedule['facility_ids'] ?? null)) {
                    return 'A daily schedule has incomplete date, time or facility information.';
                }

                $scheduleFacilityIds = array_values(array_unique(array_filter(
                    array_map('intval', $schedule['facility_ids']),
                    fn (int $id) => $id > 0
                )));
                if (! $scheduleFacilityIds) {
                    return 'Every event day must have at least one requested facility.';
                }

                $slotStart = Carbon::parse($day->toDateString() . ' ' . $schedule['time_range']['start']);
                $slotEnd = Carbon::parse($day->toDateString() . ' ' . $schedule['time_range']['end']);
                if ($slotEnd->lessThanOrEqualTo($slotStart)) {
                    return 'End time must be after start time.';
                }

                $slots[] = [
                    'start' => $slotStart,
                    'end' => $slotEnd,
                    'facility_ids' => $scheduleFacilityIds,
                    'equipment' => $schedule['equipment'] ?? [],
                    'equipment_others' => $schedule['equipment_others'] ?? [],
                    'venue_equipment' => $schedule['venue_equipment'] ?? [],
                ];
                $facilityIds = array_merge($facilityIds, $scheduleFacilityIds);
                $day->addDay();
            }

            $facilityIds = array_values(array_unique($facilityIds));
        } else {
            $facilityIds = $payload['facility_ids'] ?? (isset($payload['facility_id']) ? [$payload['facility_id']] : []);
            if (! is_array($facilityIds)) {
                return 'Facility information in the submission is invalid.';
            }
            $facilityIds = array_values(array_unique(array_filter(
                array_map('intval', $facilityIds),
                fn (int $id) => $id > 0
            )));
            if (! $facilityIds || ! is_array($timeRange) || empty($timeRange['start']) || empty($timeRange['end'])
                || ! is_string($timeRange['start']) || ! Carbon::hasFormat($timeRange['start'], 'H:i')
                || ! is_string($timeRange['end']) || ! Carbon::hasFormat($timeRange['end'], 'H:i')) {
                return 'Incomplete date/time or facility information in the submission.';
            }

            for ($day = $startDay->copy(); $day->lte($endDay); $day->addDay()) {
                $slotStart = Carbon::parse($day->toDateString() . ' ' . $timeRange['start']);
                $slotEnd = Carbon::parse($day->toDateString() . ' ' . $timeRange['end']);
                if ($slotEnd->lessThanOrEqualTo($slotStart)) {
                    return 'End time must be after start time.';
                }
                $slots[] = [
                    'start' => $slotStart,
                    'end' => $slotEnd,
                    'facility_ids' => $facilityIds,
                    'equipment' => $payload['equipment'] ?? [],
                    'equipment_others' => $payload['equipment_others'] ?? [],
                    'venue_equipment' => $payload['venue_equipment'] ?? [],
                ];
            }
        }

        if (! $facilityIds) {
            return 'Facility information in the submission is invalid.';
        }
        $facilitiesById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
        if ($facilitiesById->count() !== count($facilityIds)) {
            return 'One or more requested facilities could not be found.';
        }

        foreach ($facilitiesById as $facility) {
            if (! $facility->isAvailable()) {
                return "{$facility->name} is currently {$facility->availability_status} and cannot be booked.";
            }
        }

        $requester = $submission->requester;
        if (!$requester) {
            return 'Requester account not found.';
        }

        $baseCode  = 'BKG-' . now()->format('YmdHis') . '-' . $facilityIds[0] . '-' . Str::upper(Str::random(6));
        $dayCount  = count($slots);

        $booking = DB::transaction(function () use ($slots, $dayCount, $baseCode, $requester, $submission, $payload, $facilityIds) {
            $lockedFacilities = Facility::whereIn('id', $facilityIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedFacilities->count() !== count($facilityIds)) {
                return 'One or more requested facilities could not be found.';
            }

            foreach ($lockedFacilities as $facility) {
                if (! $facility->isAvailable()) {
                    return "{$facility->name} is currently {$facility->availability_status} and cannot be booked.";
                }
            }

            foreach ($slots as $slot) {
                $conflictExists = Booking::whereHas('facilities', fn ($query) => $query->whereIn('facility_id', $slot['facility_ids']))
                    ->whereIn('status', ['reserved', 'rescheduled', 'booked'])
                    ->where('start_time', '<', $slot['end'])
                    ->where('end_time', '>', $slot['start'])
                    ->exists();

                if ($conflictExists) {
                    return 'One or more requested facilities are already booked on ' . $slot['start']->format('M d, Y') . ' at the requested time.';
                }
            }

            // All requested facilities and event days are booked together or not at all.
            $first = null;
            foreach ($slots as $i => $slot) {
                $details = [
                    'form_submission_id' => $submission->id,
                    'equipment'          => $slot['equipment'],
                    'equipment_others'   => $slot['equipment_others'],
                ];
                if ($slot['venue_equipment']) {
                    $details['venue_equipment'] = $slot['venue_equipment'];
                }
                if ($dayCount > 1) {
                    $details['multi_day'] = ['day' => $i + 1, 'of' => $dayCount];
                }

                $created = Booking::create([
                    'requester_id'       => $requester->id,
                    'start_time'         => $slot['start'],
                    'end_time'           => $slot['end'],
                    'requester_type'     => $submission->requester_type,
                    'requester_unit'     => $submission->requester_unit,
                    'status'             => 'reserved',
                    'request_method'     => 'online_form',
                    'purpose'            => $payload['purpose'] ?? null,
                    'additional_details' => $details,
                    'requested_at'       => $payload['date_request'] ?? now(),
                    'approved_at'        => now(),
                    // Day 1 keeps the usual code; later days get a -D2, -D3 ... suffix
                    'booking_code'       => $i === 0 ? $baseCode : $baseCode . '-D' . ($i + 1),
                ]);

                $created->facilities()->sync($slot['facility_ids']);
                app(AuditLogService::class)->record('facilities_attached', $created, newValues: [
                    'facility_ids' => $slot['facility_ids'],
                ]);
                $first ??= $created;
            }

            $submission->markBooked();

            return $first;
        });

        if (is_string($booking)) {
            return $booking;
        }

        $this->notifications->notifyBookingCreated(
            $submission->requester_id,
            $submission->id,
            $booking->id,
            $booking->booking_code
        );

        return $booking;
    }

    public function createDirectBooking(array $data, int $adminId): Booking
    {
        $startDateTime = Carbon::parse($data['date_activity'] . ' ' . $data['start_time']);
        $endDateTime   = Carbon::parse($data['date_activity'] . ' ' . $data['end_time']);
        if ($startDateTime->lt(now())) {
            throw ValidationException::withMessages(['date_activity' => 'A direct reservation cannot start in the past.']);
        }

        $facilityIds = array_values(array_unique(array_map('intval', $data['facility_ids'])));
        $bookingCode = 'BKG-' . now()->format('YmdHis') . '-' . head($facilityIds) . '-' . Str::upper(Str::random(6));
        [$booking, $conflictingBookings] = DB::transaction(function () use ($facilityIds, $startDateTime, $endDateTime, $data, $adminId, $bookingCode) {
            $facilities = Facility::whereIn('id', $facilityIds)->orderBy('id')->lockForUpdate()->get();
            if ($facilities->count() !== count($facilityIds)) {
                throw ValidationException::withMessages(['facility_ids' => 'One or more selected facilities could not be found.']);
            }

            $unavailable = $facilities->first(fn (Facility $facility) => ! $facility->isAvailable());
            if ($unavailable) {
                throw ValidationException::withMessages(['facility_ids' => $unavailable->name . ' is not currently available.']);
            }

            $conflictingBookings = Booking::overlapping($facilityIds, $startDateTime, $endDateTime)
                ->with('requester')
                ->lockForUpdate()
                ->get();
            foreach ($conflictingBookings as $conflictingBooking) {
                $conflictingBooking->status = 'pending';
                $conflictingBooking->save();
            }
            $preemptedSubmissionIds = $conflictingBookings
                ->map(fn (Booking $conflict) => $conflict->additional_details['form_submission_id'] ?? null)
                ->filter()
                ->unique()
                ->values();
            if ($preemptedSubmissionIds->isNotEmpty()) {
                FormSubmission::whereIn('id', $preemptedSubmissionIds)
                    ->where('status', 'reserved')
                    ->lockForUpdate()
                    ->get()
                    ->each(function (FormSubmission $submission): void {
                        $submission->status = 'pending';
                        $submission->save();
                    });
            }

            $equipment = $this->buildEquipmentArray($data);
            $booking = Booking::create([
                'requester_id'       => $adminId,
                'start_time'         => $startDateTime,
                'end_time'           => $endDateTime,
                'requester_type'     => 'admin',
                'requester_unit'     => 'GSU Office',
                'status'             => 'reserved',
                'request_method'     => 'direct_admin',
                'purpose'            => $data['purpose'],
                'additional_details' => [
                    'equipment' => $equipment,
                    'equipment_others' => FormSubmission::otherEquipmentFrom($data),
                    'requester_name' => $data['requester_name'],
                ],
                'requested_at'       => now(),
                'approved_at'        => now(),
                'booking_code'       => $bookingCode,
            ]);
            $booking->facilities()->sync($facilityIds);
            app(AuditLogService::class)->record('facilities_attached', $booking, newValues: [
                'facility_ids' => $facilityIds,
            ]);

            $submission = FormSubmission::create([
                'type'           => 'facilities_utilization',
                'requester_id'   => $adminId,
                'requester_type' => 'admin',
                'requester_unit' => 'GSU Office',
                'status'         => 'reserved',
                'payload'        => [
                    'control_no'      => $bookingCode,
                    'date_request'    => now()->toDateString(),
                    'requester_name'  => $data['requester_name'],
                    'client_name'     => $data['requester_name'],
                    'contact_number'  => $data['requester_contact'] ?? null,
                    'date_activity'   => $data['date_activity'],
                    'time_range'      => ['start' => $data['start_time'], 'end' => $data['end_time']],
                    'facility_id'     => head($facilityIds),
                    'facility_ids'    => $facilityIds,
                    'facility_names'  => $facilities->pluck('name')->all(),
                    'purpose'         => $data['purpose'],
                    'number_of_persons' => isset($data['number_of_persons']) ? (int) $data['number_of_persons'] : null,
                    'equipment'       => $equipment,
                    'equipment_others' => FormSubmission::otherEquipmentFrom($data),
                    'approved_datetime' => now()->format('M d, Y h:i A'),
                    'is_direct_booking' => true,
                ],
            ]);

            $details = $booking->additional_details ?? [];
            $details['form_submission_id'] = $submission->id;
            $booking->additional_details = $details;
            $booking->save();

            return [$booking, $conflictingBookings];
        });

        foreach ($conflictingBookings as $conflictingBooking) {
            if ($conflictingBooking->requester) {
                $this->notifications->notifyBookingPreempted(
                    $conflictingBooking->requester_id,
                    $conflictingBooking->id,
                    $conflictingBooking->booking_code
                );
            }
        }

        return $booking;
    }

    public function buildEquipmentArray(array $data, array $existingEquipment = []): array
    {
        return [
            'monobloc_chair' => (int) ($data['qty_monobloc'] ?? ($existingEquipment['monobloc_chair'] ?? 0)),
            'table'          => (int) ($data['qty_table'] ?? ($existingEquipment['table'] ?? 0)),
            'electric_fan'   => (int) ($data['qty_fan'] ?? ($existingEquipment['electric_fan'] ?? 0)),
            'rostrum'        => (int) ($data['qty_rostrum'] ?? ($existingEquipment['rostrum'] ?? 0)),
            'flag'           => (int) ($data['qty_flag'] ?? ($existingEquipment['flag'] ?? 0)),
            'sound'          => (int) ($data['qty_sound'] ?? ($existingEquipment['sound'] ?? 0)),
            'led'            => (int) ($data['qty_led'] ?? ($existingEquipment['led'] ?? 0)),
        ];
    }
}