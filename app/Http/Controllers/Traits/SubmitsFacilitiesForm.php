<?php

namespace App\Http\Controllers\Traits;

use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Str;

trait SubmitsFacilitiesForm
{
    /** The request created by the last handleStoreFacilities() call; callers enrich this exact row. */
    protected ?FormSubmission $storedSubmission = null;

    abstract protected function requesterType(): string;

    abstract protected function requesterUnit(): string;

    abstract protected function submittedRedirectRoute(): string;

    protected function handleStoreFacilities(StoreFacilitiesUtilizationRequest $request): \Illuminate\Http\RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validated();

        $dailySchedules = array_map(function (array $schedule): array {
            $facilityIds = array_map('intval', $schedule['facility_ids']);
            $facilitiesById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
            $facilities = collect($facilityIds)
                ->map(fn (int $facilityId) => $facilitiesById->get($facilityId))
                ->filter()
                ->values();

            return [
                'date' => $schedule['date'],
                'time_range' => [
                    'start' => $schedule['start_time'],
                    'end' => $schedule['end_time'],
                ],
                'facility_ids' => $facilityIds,
                'facility_names' => $facilities->pluck('name')->all(),
                'equipment' => $this->equipmentData($schedule),
                'equipment_others' => FormSubmission::otherEquipmentFrom($schedule),
            ];
        }, $validated['daily_schedules'] ?? []);

        $facilityIds = $dailySchedules
            ? array_values(array_unique(array_merge(...array_column($dailySchedules, 'facility_ids'))))
            : array_map('intval', $validated['facility_ids']);
        $facilitiesById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
        $facilities = collect($facilityIds)
            ->map(fn (int $facilityId) => $facilitiesById->get($facilityId))
            ->filter()
            ->values();
        $facilityNames = $facilities->pluck('name')->all();
        $firstSchedule = $dailySchedules[0] ?? null;

        // Handle payment attachment upload
        $paymentAttachmentPath = null;
        if ($request->hasFile('payment_attachment')) {
            $paymentAttachmentPath = $request->file('payment_attachment')->store('receipts', 'payment_receipts');
        }

        $attachmentPaths = [];
        foreach ($request->file('attachments', []) as $attachment) {
            $attachmentPaths[] = $attachment->store('attachments', 'payment_receipts');
        }

        $payload = [
            'control_no'      => null,
            'date_request'    => now()->toDateString(),
            'requester_name'  => $user->name,
            'requester_email' => $user->email,
            'requester_unit'  => $this->requesterUnit(),
            'date_activity'   => $validated['date_activity'],
            // Last day of a multi-day event; null for single-day requests
            'date_end'        => (!empty($validated['date_end']) && $validated['date_end'] !== $validated['date_activity']) ? $validated['date_end'] : null,
            'time_range'      => [
                'start' => $firstSchedule['time_range']['start'] ?? ($validated['start_time'] ?? null),
                'end'   => $firstSchedule['time_range']['end'] ?? ($validated['end_time'] ?? null),
            ],
            'facility_id'     => $facilityIds[0],
            'facility_ids'    => $facilityIds,
            'facility_name'   => $facilityNames[0],
            'facility_names'  => $facilityNames,
            'venue_others'    => $validated['venue_others'] ?? '',
            'purpose'         => $validated['purpose'],
            'number_of_persons' => (int) $validated['number_of_persons'],
            'street_address'  => $validated['street_address'] ?? null,
            'barangay'        => $validated['barangay'] ?? null,
            'city_municipality' => $validated['city_municipality'] ?? null,
            'province'        => $validated['province'] ?? null,
            'country'         => $validated['country'] ?? null,
            'address'         => collect([
                $validated['street_address'] ?? null,
                $validated['barangay'] ?? null,
                $validated['city_municipality'] ?? null,
                $validated['province'] ?? null,
                $validated['country'] ?? null,
            ])->filter()->implode(', '),
            'equipment'       => $firstSchedule['equipment'] ?? $this->equipmentData($validated),
            // "Other equipment" rows (Add item); read by bookings, PDFs, tickets and the records ledger
            'equipment_others' => $firstSchedule['equipment_others'] ?? $this->otherEquipmentRows($validated),
            ...($dailySchedules ? ['daily_schedules' => $dailySchedules] : []),
        ];

        if ($attachmentPaths) {
            $payload['attachments'] = $attachmentPaths;
        }

        // Determine initial status and payment_status
        $status = $paymentAttachmentPath ? 'pending_payment' : 'pending';
        $paymentStatus = $paymentAttachmentPath ? 'payment_uploaded' : 'not_required';

        $submission = FormSubmission::create([
            'type'           => 'facilities_utilization',
            'requester_id'   => $user->id,
            'requester_type' => $this->requesterType(),
            'requester_unit' => $this->requesterUnit(),
            'status'         => $status,
            'payload'        => $payload,
            'payment_attachment' => $paymentAttachmentPath,
            'payment_status' => $paymentStatus,
        ]);
        $this->storedSubmission = $submission;

        $notifications = app(NotificationService::class);
        $notifications->notifyFormSubmitted($user->id, $submission->id);
        $notifications->notifyFacilityTeam(
            'form_pending_admin',
            'New facilities request from ' . $this->requesterType(),
            $this->requesterUnit() . ' submitted a new utilization request.',
            ['submission_id' => $submission->id]
        );

        return redirect()->route($this->submittedRedirectRoute())
            ->with('status', 'Facilities utilization request submitted to GSU.');
    }

    /** Add-item rows, plus the legacy single "Other equipment" text box (as one item) if a form still sends it. */
    private function otherEquipmentRows(array $validated): array
    {
        $rows = FormSubmission::otherEquipmentFrom($validated);
        $legacy = trim((string) ($validated['equipment_other'] ?? ''));

        return $legacy === '' ? $rows : [...$rows, ['name' => $legacy, 'qty' => 1]];
    }

    private function equipmentData(array $input): array
    {
        return [
            'monobloc_chair' => (int) ($input['qty_monobloc'] ?? 0),
            'table' => (int) ($input['qty_table'] ?? 0),
            'electric_fan' => (int) ($input['qty_fan'] ?? 0),
            'rostrum' => (int) ($input['qty_rostrum'] ?? 0),
            'flag' => (int) ($input['qty_flag'] ?? 0),
            'sound' => (int) ($input['qty_sound'] ?? 0),
            'led' => (int) ($input['qty_led'] ?? 0),
        ];
    }

    protected function handleIndexFacilities()
    {
        $user = Auth::user();

        return FormSubmission::with('requester')
            ->where('type', 'facilities_utilization')
            ->where('requester_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate(10);
    }
}
