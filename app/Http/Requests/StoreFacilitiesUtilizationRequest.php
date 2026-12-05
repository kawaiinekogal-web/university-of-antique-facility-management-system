<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Rules\OperatingHours;
use App\Rules\WithinVenueCapacity;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFacilitiesUtilizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // College / org requests are filed under the account's unit name (requesterUnit())
        if ($this->routeIs('college.requests.facilities.store', 'org.requests.facilities.store') && $this->user()) {
            $this->merge(['account_unit' => $this->routeIs('college.*') ? $this->user()->college_name : $this->user()->organization_name]);
        }

        if (! $this->exists('facility_ids') && $this->filled('facility_id')) {
            $this->merge(['facility_ids' => [$this->input('facility_id')]]);
        }
        if ($this->boolean('noted_signatory_na')) {
            $this->merge(['noted_signatory_id' => 'na']);
        }
    }

    public function rules(): array
    {
        $requiresAddress = $this->routeIs('public.request.store');
        $multiDay = $this->isMultiDayRequest();
        $purposeRules = ['required', 'string', 'max:500'];
        if (! $requiresAddress) {
            $purposeRules[] = 'min:100';
        }

        $facilityAvailability = function ($attribute, $value, $fail) {
            if (! is_array($value) || collect($value)->contains(fn ($id) => ! is_scalar($id) || ! is_numeric($id))) {
                return;
            }
            $ids = array_map('intval', $value);
            if (count($ids) !== count(array_unique($ids))) {
                return;
            }

            $facilities = Facility::whereIn('id', $ids)->get();
            if ($facilities->count() !== count($ids)) {
                return;
            }

            foreach ($facilities as $facility) {
                if (! $facility->isAvailableForRental()) {
                    $fail($facility->name . ' is not available for rental requests.');
                    return;
                }

                if (! $facility->isAvailable()) {
                    $fail($facility->name . ' is currently unavailable for requests.');
                    return;
                }
            }
        };
        $dailySchedules = $this->input('daily_schedules');
        $capacityRules = $multiDay && is_array($dailySchedules)
            ? array_map(
                fn ($schedule) => new WithinVenueCapacity(is_array($schedule) ? ($schedule['facility_ids'] ?? null) : null),
                $dailySchedules
            )
            : [new WithinVenueCapacity($this->input('facility_ids'))];

        $equipmentRules = $multiDay
            ? [
                'qty_monobloc' => ['prohibited'],
                'qty_table' => ['prohibited'],
                'qty_fan' => ['prohibited'],
                'qty_rostrum' => ['prohibited'],
                'qty_flag' => ['prohibited'],
                'qty_sound' => ['prohibited'],
                'qty_led' => ['prohibited'],
                'equipment_other' => ['prohibited'],
                'other_equipment' => ['prohibited'],
            ]
            : [
                'qty_monobloc' => 'nullable|integer|min:0',
                'qty_table' => 'nullable|integer|min:0',
                'qty_fan' => 'nullable|integer|min:0',
                'qty_rostrum' => 'nullable|integer|min:0',
                'qty_flag' => 'nullable|integer|min:0',
                'qty_sound' => 'nullable|integer|min:0',
                'qty_led' => 'nullable|integer|min:0',
                'equipment_other' => 'nullable|string|max:255',
                ...FormSubmission::OTHER_EQUIPMENT_RULES,
            ];

        return [
            'account_unit' => [Rule::requiredIf($this->user() && $this->routeIs('college.requests.facilities.store', 'org.requests.facilities.store')), 'nullable', 'string'],
            'date_activity' => 'required|date|after_or_equal:' . now()->addDays(30)->toDateString(),
            // Optional last day for multi-day events, up to 14 days in total
            'date_end'      => [
                'nullable',
                'date',
                'after_or_equal:date_activity',
                function ($attribute, $value, $fail) {
                    $start = $this->input('date_activity');
                    if ($start && $value && Carbon::parse($start)->diffInDays(Carbon::parse($value)) > 13) {
                        $fail('A multi-day event can last at most 14 days.');
                    }
                },
            ],
            'start_time' => $multiDay ? ['prohibited'] : ['required', 'date_format:H:i', new OperatingHours],
            'end_time' => $multiDay ? ['prohibited'] : ['required', 'date_format:H:i', 'after:start_time', new OperatingHours],
            'facility_ids.*' => $multiDay ? ['prohibited'] : ['required', 'integer', 'distinct', 'exists:facilities,id'],
            'facility_ids' => $multiDay
                ? ['prohibited']
                : ['required', 'array', 'min:1', $facilityAvailability],
            'daily_schedules' => $multiDay
                ? ['required', 'array', 'list', 'min:2', 'max:14']
                : ['prohibited'],
            'daily_schedules.*' => [
                'required',
                'array:date,start_time,end_time,facility_ids,qty_monobloc,qty_table,qty_fan,qty_rostrum,qty_flag,qty_sound,qty_led,other_equipment',
            ],
            'daily_schedules.*.date' => ['required', 'date_format:Y-m-d'],
            'daily_schedules.*.start_time' => ['required', 'date_format:H:i', new OperatingHours],
            'daily_schedules.*.end_time' => [
                'required',
                'date_format:H:i',
                new OperatingHours,
                function ($attribute, $value, $fail) {
                    if (! preg_match('/^daily_schedules\.(\d+)\.end_time$/', $attribute, $matches)) {
                        return;
                    }
                    $startTime = $this->input('daily_schedules.' . $matches[1] . '.start_time');
                    if (is_string($startTime) && is_string($value) && $value <= $startTime) {
                        $fail('The end time must be later than the start time.');
                    }
                },
            ],
            'daily_schedules.*.facility_ids' => $multiDay
                ? ['required', 'array', 'min:1', $facilityAvailability]
                : ['prohibited'],
            'daily_schedules.*.facility_ids.*' => $multiDay
                ? ['required', 'integer', 'distinct', 'exists:facilities,id']
                : ['prohibited'],
            'daily_schedules.*.qty_monobloc' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_table' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_fan' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_rostrum' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_flag' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_sound' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.qty_led' => ['nullable', 'integer', 'min:0'],
            'daily_schedules.*.other_equipment' => ['nullable', 'array', 'max:10'],
            'daily_schedules.*.other_equipment.*.name' => ['nullable', 'string', 'max:100'],
            'daily_schedules.*.other_equipment.*.qty' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'purpose'       => $purposeRules,
            'street_address' => [Rule::requiredIf($requiresAddress), 'nullable', 'string', 'max:255'],
            'barangay' => [Rule::requiredIf($requiresAddress), 'nullable', 'string', 'max:120'],
            'city_municipality' => [Rule::requiredIf($requiresAddress), 'nullable', 'string', 'max:120'],
            'province' => [Rule::requiredIf($requiresAddress), 'nullable', 'string', 'max:120', Rule::in(\App\Http\Controllers\AddressLookupController::PROVINCES)],
            'country' => [Rule::requiredIf($requiresAddress), 'nullable', 'string', 'max:80', Rule::in(['Philippines'])],
            'number_of_persons' => ['required', 'integer', 'min:1', 'max:100000', ...$capacityRules],
            'venue_others'  => 'nullable|string|max:255',

            // Noted by (signatory)
            'noted_signatory_id' => 'nullable|string',
            'noted_signatory_custom' => 'nullable|string|max:255',
            'noted_signatory_na' => 'nullable|boolean',

            // Receipt and supporting documents
            'payment_attachment' => [
                'nullable',
                Rule::prohibitedIf(fn () => $this->routeIs('public.request.store')),
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:10240',
            ],
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => [
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:10240',
            ],
            ...$equipmentRules,
        ];
    }

    public function messages(): array
    {
        return [
            'facility_ids.required' => 'Select at least one venue.',
            'date_activity.required' => 'Pick the date of the activity.',
            'start_time.required' => 'Enter a start time.',
            'end_time.required' => 'Enter an end time.',
            'end_time.after' => 'The end time must be later than the start time.',
            'daily_schedules.*.end_time.after' => 'The end time must be later than the start time.',
            'daily_schedules.required' => 'Enter a complete schedule for every selected day.',
            'daily_schedules.*.facility_ids.required' => 'Select at least one venue for this day.',
            'daily_schedules.*.facility_ids.min' => 'Select at least one venue for this day.',
            'purpose.required' => 'Describe what the venue will be used for.',
            'purpose.min' => 'Describe the event in at least 100 characters.',
            'number_of_persons.required' => 'Enter the number of persons attending.',
            'account_unit.required' => $this->routeIs('college.*')
                ? "Your account has no college name yet, so this request can't be filed. Ask the GSU administrator to add your college to your account."
                : "Your account has no organization name yet, so this request can't be filed. Ask the GSU administrator to add your organization to your account.",
            'province.in' => 'Requests are accepted from Western Visayas (Region VI) only: Aklan, Antique, Capiz, Guimaras, Iloilo or Negros Occidental.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $data = $validator->getData();
            $multiDay = $this->isMultiDayRequest();
            if ($multiDay) {
                foreach (['date_activity', 'date_end', 'daily_schedules'] as $field) {
                    if ($validator->errors()->has($field)) {
                        return;
                    }
                }
                foreach ($validator->errors()->keys() as $errorKey) {
                    if (str_starts_with($errorKey, 'daily_schedules.')) {
                        return;
                    }
                }

                $schedules = $data['daily_schedules'] ?? [];
                $startDay = Carbon::parse($data['date_activity'])->startOfDay();
                $endDay = Carbon::parse($data['date_end'])->startOfDay();
                $expectedDays = $startDay->diffInDays($endDay) + 1;
                if (count($schedules) !== $expectedDays) {
                    $validator->errors()->add('daily_schedules', 'Enter one complete schedule for every selected day.');
                    return;
                }

                $day = $startDay->copy();
                foreach (array_values($schedules) as $index => $schedule) {
                    if (($schedule['date'] ?? null) !== $day->toDateString()) {
                        $validator->errors()->add(
                            "daily_schedules.{$index}.date",
                            'Each daily schedule must match a date in the selected range.'
                        );
                        return;
                    }

                    $facilityIds = array_map('intval', $schedule['facility_ids']);
                    $slotStart = Carbon::parse($day->toDateString() . ' ' . $schedule['start_time']);
                    $slotEnd = Carbon::parse($day->toDateString() . ' ' . $schedule['end_time']);
                    $conflict = Booking::query()
                        ->whereHas('facilities', fn ($query) => $query->whereIn('facilities.id', $facilityIds))
                        ->whereIn('status', ['reserved', 'rescheduled', 'booked'])
                        ->where('start_time', '<', $slotEnd)
                        ->where('end_time', '>', $slotStart)
                        ->with('facilities:id,name')
                        ->first();

                    if ($conflict) {
                        $facility = $conflict->facilities->first(fn ($facility) => in_array((int) $facility->id, $facilityIds, true));
                        $facilityName = $facility?->name ?? 'A selected facility';
                        $validator->errors()->add(
                            "daily_schedules.{$index}.start_time",
                            "{$facilityName} is reserved from {$conflict->start_time->format('g:i A')} to {$conflict->end_time->format('g:i A')} on {$day->format('M j, Y')}. Choose a time that does not overlap."
                        );
                        return;
                    }

                    $day->addDay();
                }
                return;
            }

            foreach (['date_activity', 'date_end', 'start_time', 'end_time', 'facility_ids'] as $field) {
                if ($validator->errors()->has($field)) {
                    return;
                }
            }
            foreach ($validator->errors()->keys() as $errorKey) {
                if (str_starts_with($errorKey, 'facility_ids.')) {
                    return;
                }
            }

            $facilityIds = array_map('intval', $data['facility_ids']);
            $startDay = Carbon::parse($data['date_activity'])->startOfDay();
            $endDay = Carbon::parse($data['date_end'] ?? $data['date_activity'])->startOfDay();

            for ($day = $startDay->copy(); $day->lte($endDay); $day->addDay()) {
                $slotStart = Carbon::parse($day->toDateString() . ' ' . $data['start_time']);
                $slotEnd = Carbon::parse($day->toDateString() . ' ' . $data['end_time']);
                $conflict = Booking::query()
                    ->whereHas('facilities', fn ($query) => $query->whereIn('facilities.id', $facilityIds))
                    ->whereIn('status', ['reserved', 'rescheduled', 'booked'])
                    ->where('start_time', '<', $slotEnd)
                    ->where('end_time', '>', $slotStart)
                    ->with('facilities:id,name')
                    ->first();

                if ($conflict) {
                    $facility = $conflict->facilities->first(fn ($facility) => in_array((int) $facility->id, $facilityIds, true));
                    $facilityName = $facility?->name ?? 'A selected facility';
                    $validator->errors()->add(
                        'start_time',
                        "{$facilityName} is reserved from {$conflict->start_time->format('g:i A')} to {$conflict->end_time->format('g:i A')} on {$day->format('M j, Y')}. Choose a time that does not overlap."
                    );
                    return;
                }
            }
        });
    }

    private function isMultiDayRequest(): bool
    {
        $start = $this->input('date_activity');
        $end = $this->input('date_end');

        return is_string($start)
            && is_string($end)
            && Carbon::hasFormat($start, 'Y-m-d')
            && Carbon::hasFormat($end, 'Y-m-d')
            && $end > $start;
    }

    public function attributes(): array
    {
        return [
            'date_activity' => 'date of activity',
            'date_end'      => 'end date',
            'payment_attachment' => 'payment receipt',
            'attachments.*' => 'supporting file',
            'facility_ids' => 'venue', 'facility_ids.*' => 'venue', 'number_of_persons' => 'number of persons',
            'city_municipality' => 'city/municipality', 'street_address' => 'street address',
            'noted_signatory_id' => 'noted by', 'noted_signatory_custom' => 'noted by name',
            'other_equipment.*.name' => 'other equipment name', 'other_equipment.*.qty' => 'other equipment quantity',
            'daily_schedules.*.date' => 'schedule date',
            'daily_schedules.*.start_time' => 'daily start time',
            'daily_schedules.*.end_time' => 'daily end time',
            'daily_schedules.*.facility_ids' => 'daily venue',
        ];
    }
}