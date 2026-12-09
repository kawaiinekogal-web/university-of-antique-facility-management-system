<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\FacilitiesFormPdfController;
use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use App\Models\Booking;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MultiFacilityRequestTest extends TestCase
{
    use DatabaseTransactions;

    public function test_single_and_multiple_facility_requests_reserve_all_requested_days(): void
    {
        $user = $this->user();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyBookingCreated')->times(4);
        $service = new BookingService($notifications);

        $cases = [
            ['facility_count' => 1, 'day_count' => 1],
            ['facility_count' => 2, 'day_count' => 1],
            ['facility_count' => 1, 'day_count' => 3],
            ['facility_count' => 2, 'day_count' => 3],
        ];

        foreach ($cases as $index => $case) {
            $facilities = collect(range(1, $case['facility_count']))
                ->map(fn () => $this->facility())
                ->values();
            $startDate = now()->addDays(40 + ($index * 20))->toDateString();
            $endDate = $case['day_count'] > 1
                ? Carbon::parse($startDate)->addDays($case['day_count'] - 1)->toDateString()
                : null;
            $facilityIds = $facilities->pluck('id')->all();
            $submission = $this->submission($user, $facilityIds, $startDate, $endDate);

            $result = $service->createFromSubmission($submission);

            $this->assertInstanceOf(Booking::class, $result);
            $this->assertSame('reserved', $submission->fresh()->status);

            $bookings = Booking::where('requester_id', $user->id)
                ->get()
                ->filter(fn (Booking $booking) => ($booking->additional_details['form_submission_id'] ?? null) === $submission->id)
                ->values();

            $this->assertCount($case['day_count'], $bookings);
            foreach ($bookings as $booking) {
                $this->assertEqualsCanonicalizing(
                    $facilityIds,
                    $booking->facilities->modelKeys()
                );
            }
        }
    }

    public function test_overlapping_reservations_block_submission_but_adjacent_times_remain_available(): void
    {
        $user = $this->user();
        $facility = $this->facility();
        $otherFacility = $this->facility();
        $activityDate = now()->addDays(40)->toDateString();
        $start = Carbon::parse($activityDate . ' 10:00');
        $this->reservedBooking($user, $facility, $start->copy(), $start->copy()->addHour());

        $overlapping = $this->requestValidator([
            'date_activity' => $activityDate,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'facility_ids' => [$facility->id, $otherFacility->id],
            'purpose' => str_pad('Overlapping time test', 100, ' details'),
        ]);
        $this->assertTrue($overlapping->fails());
        $this->assertArrayHasKey('start_time', $overlapping->errors()->messages());
        $this->assertStringContainsString($facility->name, $overlapping->errors()->first('start_time'));

        $adjacent = $this->requestValidator([
            'date_activity' => $activityDate,
            'start_time' => '11:00',
            'end_time' => '12:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Adjacent time test', 100, ' details'),
        ]);
        $this->assertFalse($adjacent->fails(), 'A reservation ending at the requested start time does not overlap.');

        $immediatelyBefore = $this->requestValidator([
            'date_activity' => $activityDate,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Immediately before reservation', 100, ' details'),
        ]);
        $this->assertFalse($immediatelyBefore->fails(), 'A request ending at the reservation start time does not overlap.');

        $unreservedFacility = $this->facility();
        $otherVenue = $this->requestValidator([
            'date_activity' => $activityDate,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'facility_ids' => [$unreservedFacility->id],
            'purpose' => str_pad('Same time on another facility', 100, ' details'),
        ]);
        $this->assertFalse($otherVenue->fails(), 'Another facility can be reserved at the same time.');

        $submission = $this->submission($user, [$facility->id], $activityDate);
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notifyBookingCreated');

        $result = (new BookingService($notifications))->createFromSubmission($submission);

        $this->assertIsString($result);
        $this->assertStringContainsString('already booked', $result);
        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_multi_day_request_is_blocked_when_any_day_overlaps(): void
    {
        $user = $this->user();
        $facility = $this->facility();
        $activityDate = now()->addDays(40)->toDateString();
        $conflictDate = Carbon::parse($activityDate)->addDay();
        $this->reservedBooking(
            $user,
            $facility,
            $conflictDate->copy()->setTime(10, 0),
            $conflictDate->copy()->setTime(11, 0)
        );

        $validator = $this->requestValidator([
            'date_activity' => $activityDate,
            'date_end' => $conflictDate->copy()->addDay()->toDateString(),
            'daily_schedules' => [
                ['date' => $activityDate, 'start_time' => '10:30', 'end_time' => '12:00', 'facility_ids' => [$facility->id]],
                ['date' => $conflictDate->toDateString(), 'start_time' => '10:30', 'end_time' => '12:00', 'facility_ids' => [$facility->id]],
                ['date' => $conflictDate->copy()->addDay()->toDateString(), 'start_time' => '10:30', 'end_time' => '12:00', 'facility_ids' => [$facility->id]],
            ],
            'purpose' => str_pad('Multi-day overlap test', 100, ' details'),
        ]);

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString($conflictDate->format('M j, Y'), $validator->errors()->first('daily_schedules.1.start_time'));
    }

    public function test_daily_schedules_reserve_their_own_venues_times_and_equipment(): void
    {
        $user = $this->user();
        $firstFacility = $this->facility();
        $secondFacility = $this->facility();
        $startDate = now()->addDays(40)->toDateString();
        $dates = collect(range(0, 2))->map(fn (int $offset) => Carbon::parse($startDate)->addDays($offset)->toDateString());
        $schedules = [
            [
                'date' => $dates[0],
                'time_range' => ['start' => '09:00', 'end' => '11:00'],
                'facility_ids' => [$firstFacility->id],
                'equipment' => ['monobloc_chair' => 20],
                'equipment_others' => [],
                'venue_equipment' => [
                    (string) $firstFacility->id => [
                        'facility_id' => $firstFacility->id,
                        'facility_name' => $firstFacility->name,
                        'equipment' => ['monobloc_chair' => 20],
                        'equipment_others' => [],
                    ],
                ],
            ],
            [
                'date' => $dates[1],
                'time_range' => ['start' => '13:00', 'end' => '16:00'],
                'facility_ids' => [$secondFacility->id],
                'equipment' => ['sound' => 1],
                'equipment_others' => [['name' => 'Projector', 'qty' => 1]],
                'venue_equipment' => [
                    (string) $secondFacility->id => [
                        'facility_id' => $secondFacility->id,
                        'facility_name' => $secondFacility->name,
                        'equipment' => ['sound' => 1],
                        'equipment_others' => [['name' => 'Projector', 'qty' => 1]],
                    ],
                ],
            ],
            [
                'date' => $dates[2],
                'time_range' => ['start' => '10:00', 'end' => '12:00'],
                'facility_ids' => [$firstFacility->id, $secondFacility->id],
                'equipment' => ['table' => 3],
                'equipment_others' => [],
                'venue_equipment' => [
                    (string) $firstFacility->id => [
                        'facility_id' => $firstFacility->id,
                        'facility_name' => $firstFacility->name,
                        'equipment' => ['table' => 1],
                        'equipment_others' => [],
                    ],
                    (string) $secondFacility->id => [
                        'facility_id' => $secondFacility->id,
                        'facility_name' => $secondFacility->name,
                        'equipment' => ['table' => 2],
                        'equipment_others' => [],
                    ],
                ],
            ],
        ];
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $user->id,
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'pending',
            'payload' => [
                'facility_ids' => [$firstFacility->id, $secondFacility->id],
                'date_activity' => $dates[0],
                'date_end' => $dates[2],
                'time_range' => $schedules[0]['time_range'],
                'daily_schedules' => $schedules,
                'date_request' => now()->toDateString(),
                'purpose' => 'Different venues and schedules for each event day.',
            ],
        ]);
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyBookingCreated')->once();

        $result = (new BookingService($notifications))->createFromSubmission($submission);

        $this->assertInstanceOf(Booking::class, $result);
        $bookings = Booking::where('requester_id', $user->id)
            ->get()
            ->filter(fn (Booking $booking) => ($booking->additional_details['form_submission_id'] ?? null) === $submission->id)
            ->sortBy('start_time')
            ->values();

        $this->assertCount(3, $bookings);
        foreach ($bookings as $index => $booking) {
            $schedule = $schedules[$index];
            $this->assertSame($schedule['date'] . ' ' . $schedule['time_range']['start'], $booking->start_time->format('Y-m-d H:i'));
            $this->assertSame($schedule['date'] . ' ' . $schedule['time_range']['end'], $booking->end_time->format('Y-m-d H:i'));
            $this->assertEqualsCanonicalizing($schedule['facility_ids'], $booking->facilities->modelKeys());
            $this->assertSame($schedule['equipment'], $booking->additional_details['equipment']);
            $this->assertSame($schedule['equipment_others'], $booking->additional_details['equipment_others']);
            $this->assertSame($schedule['venue_equipment'], $booking->additional_details['venue_equipment']);
        }
    }

    public function test_per_venue_equipment_must_match_selected_facilities(): void
    {
        $firstFacility = $this->facility();
        $secondFacility = $this->facility();
        $date = now()->addDays(40)->toDateString();

        $singleDay = $this->requestValidator([
            'date_activity' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$firstFacility->id, $secondFacility->id],
            'venue_equipment' => [
                (string) $firstFacility->id => [
                    'qty_monobloc' => 5,
                    'qty_flag' => 0,
                    'qty_sound' => 0,
                    'qty_led' => 0,
                ],
            ],
            'purpose' => str_pad('Venue equipment validation test', 100, ' details'),
        ]);
        $this->assertTrue($singleDay->fails());
        $this->assertArrayHasKey('venue_equipment', $singleDay->errors()->messages());

        $nextDate = Carbon::parse($date)->addDay()->toDateString();
        $multiDay = $this->requestValidator([
            'date_activity' => $date,
            'date_end' => $nextDate,
            'daily_schedules' => [
                [
                    'date' => $date,
                    'start_time' => '09:00',
                    'end_time' => '10:00',
                    'facility_ids' => [$firstFacility->id],
                    'venue_equipment' => [(string) $secondFacility->id => [
                        'qty_table' => 1,
                        'qty_flag' => 0,
                        'qty_sound' => 0,
                        'qty_led' => 0,
                    ]],
                ],
                [
                    'date' => $nextDate,
                    'start_time' => '09:00',
                    'end_time' => '10:00',
                    'facility_ids' => [$firstFacility->id],
                    'venue_equipment' => [(string) $firstFacility->id => [
                        'qty_table' => 1,
                        'qty_flag' => 0,
                        'qty_sound' => 0,
                        'qty_led' => 0,
                    ]],
                ],
            ],
            'purpose' => str_pad('Daily venue equipment validation test', 100, ' details'),
        ]);
        $this->assertTrue($multiDay->fails());
        $this->assertArrayHasKey('daily_schedules.0.venue_equipment', $multiDay->errors()->messages());

        $binaryQuantity = $this->requestValidator([
            'date_activity' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$firstFacility->id],
            'venue_equipment' => [
                (string) $firstFacility->id => [
                    'qty_flag' => 2,
                    'qty_sound' => 0,
                    'qty_led' => 1,
                ],
            ],
            'purpose' => str_pad('Binary equipment quantity test', 100, ' details'),
        ]);
        $this->assertTrue($binaryQuantity->fails());
        $this->assertArrayHasKey(
            "venue_equipment.{$firstFacility->id}.qty_flag",
            $binaryQuantity->errors()->messages()
        );
    }

    public function test_daily_schedule_validation_requires_full_coverage_and_rejects_day_specific_conflicts(): void
    {
        $user = $this->user();
        $firstFacility = $this->facility();
        $secondFacility = $this->facility();
        $startDate = now()->addDays(40)->toDateString();
        $dates = collect(range(0, 2))->map(fn (int $offset) => Carbon::parse($startDate)->addDays($offset)->toDateString());
        $schedules = [
            ['date' => $dates[0], 'start_time' => '09:00', 'end_time' => '11:00', 'facility_ids' => [$firstFacility->id]],
            ['date' => $dates[1], 'start_time' => '10:30', 'end_time' => '12:00', 'facility_ids' => [$secondFacility->id]],
            ['date' => $dates[2], 'start_time' => '13:00', 'end_time' => '15:00', 'facility_ids' => [$firstFacility->id]],
        ];

        $missingDay = $this->requestValidator([
            'date_activity' => $dates[0],
            'date_end' => $dates[2],
            'daily_schedules' => array_slice($schedules, 0, 2),
            'purpose' => str_pad('Missing daily schedule test', 100, ' details'),
        ]);
        $this->assertTrue($missingDay->fails());
        $this->assertStringContainsString('one complete schedule for every selected day', $missingDay->errors()->first('daily_schedules'));

        $this->reservedBooking(
            $user,
            $secondFacility,
            Carbon::parse($dates[1] . ' 11:00'),
            Carbon::parse($dates[1] . ' 12:00')
        );
        $conflictingDay = $this->requestValidator([
            'date_activity' => $dates[0],
            'date_end' => $dates[2],
            'daily_schedules' => $schedules,
            'purpose' => str_pad('Daily schedule conflict test', 100, ' details'),
        ]);

        $this->assertTrue($conflictingDay->fails());
        $this->assertFalse($conflictingDay->errors()->has('daily_schedules'));
        $this->assertStringContainsString($secondFacility->name, $conflictingDay->errors()->first('daily_schedules.1.start_time'));
    }

    public function test_daily_schedules_allow_reusing_a_venue_but_reject_duplicates_within_a_day(): void
    {
        $facility = $this->facility();
        $startDate = now()->addDays(40)->toDateString();
        $dates = collect(range(0, 2))->map(fn (int $offset) => Carbon::parse($startDate)->addDays($offset)->toDateString());
        $schedules = $dates->map(fn (string $date) => [
            'date' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
        ])->all();
        $sharedPayload = [
            'date_activity' => $dates[0],
            'date_end' => $dates[2],
            'purpose' => str_pad('Repeated venue daily schedule test', 100, ' details'),
        ];

        $reusedVenue = $this->requestValidator([
            ...$sharedPayload,
            'daily_schedules' => $schedules,
        ]);
        $this->assertFalse($reusedVenue->fails(), $reusedVenue->errors()->toJson());

        $schedules[0]['facility_ids'][] = $facility->id;
        $duplicateVenue = $this->requestValidator([
            ...$sharedPayload,
            'daily_schedules' => $schedules,
        ]);
        $this->assertTrue($duplicateVenue->fails());
        $this->assertSame(
            'A venue may only be selected once per day.',
            $duplicateVenue->errors()->first('daily_schedules.0.facility_ids')
        );
    }

    public function test_requestable_catalog_ids_are_validated_for_single_and_daily_venue_allocations(): void
    {
        $facility = $this->facility();
        $equipment = Equipment::create([
            'name' => 'Catalog Validation Item', 'category' => 'additional', 'total_quantity' => 0,
            'is_active' => true, 'is_requestable' => true,
        ]);
        $date = now()->addDays(40)->toDateString();
        $venueEquipment = [
            (string) $facility->id => [
                'qty_flag' => 0,
                'qty_sound' => 0,
                'qty_led' => 0,
                'catalog_equipment' => [(string) $equipment->id => 2],
            ],
        ];

        $singleDay = $this->requestValidator([
            'date_activity' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'venue_equipment' => $venueEquipment,
            'purpose' => str_pad('Requestable catalog validation', 100, ' details'),
        ]);
        $this->assertFalse($singleDay->fails());

        $multiDay = $this->requestValidator([
            'date_activity' => $date,
            'date_end' => Carbon::parse($date)->addDay()->toDateString(),
            'daily_schedules' => [
                ['date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'facility_ids' => [$facility->id], 'venue_equipment' => $venueEquipment],
                ['date' => Carbon::parse($date)->addDay()->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00', 'facility_ids' => [$facility->id], 'venue_equipment' => $venueEquipment],
            ],
            'purpose' => str_pad('Daily requestable catalog validation', 100, ' details'),
        ]);
        $this->assertFalse($multiDay->fails());

        $equipment->update(['is_requestable' => false]);
        $inactiveOption = $this->requestValidator([
            'date_activity' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'venue_equipment' => $venueEquipment,
            'purpose' => str_pad('Disabled catalog validation', 100, ' details'),
        ]);
        $this->assertTrue($inactiveOption->fails());
        $this->assertArrayHasKey(
            "venue_equipment.{$facility->id}.catalog_equipment.{$equipment->id}",
            $inactiveOption->errors()->messages()
        );
    }

    public function test_daily_guest_quote_prices_each_venue_for_the_days_it_is_used(): void
    {
        $user = $this->user();
        $firstFacility = $this->facility();
        $secondFacility = $this->facility();
        $startDate = now()->addDays(40)->toDateString();
        $dates = collect(range(0, 2))->map(fn (int $offset) => Carbon::parse($startDate)->addDays($offset)->toDateString());
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $user->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Guest',
            'status' => 'pending',
            'payload' => [
                'facility_ids' => [$firstFacility->id, $secondFacility->id],
                'date_activity' => $dates[0],
                'date_end' => $dates[2],
                'number_of_persons' => 20,
                'guest_pricing' => ['rates' => [
                    (string) $firstFacility->id => 100,
                    (string) $secondFacility->id => 200,
                ]],
                'daily_schedules' => [
                    ['date' => $dates[0], 'time_range' => ['start' => '09:00', 'end' => '11:00'], 'facility_ids' => [$firstFacility->id]],
                    ['date' => $dates[1], 'time_range' => ['start' => '13:00', 'end' => '16:00'], 'facility_ids' => [$secondFacility->id]],
                    ['date' => $dates[2], 'time_range' => ['start' => '10:00', 'end' => '12:00'], 'facility_ids' => [$firstFacility->id]],
                ],
            ],
        ]);

        $quote = $submission->rentalQuote();

        $this->assertSame(400.0, $quote['total']);
        $this->assertTrue($quote['complete']);
        $this->assertCount(3, $quote['schedule_rows']);
        $this->assertSame(['2', '1'], array_column($quote['rows'], 'days'));
    }

    public function test_single_legacy_facility_id_is_normalized_and_thirty_day_notice_is_enforced(): void
    {
        $facility = $this->facility();
        $request = StoreFacilitiesUtilizationRequest::create('/college/requests/facilities', 'POST', [
            'last_name' => 'User',
            'date_activity' => now()->addDays(30)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_id' => $facility->id,
            'purpose' => str_pad('Legacy single-facility request', 100, ' details'),
            'number_of_persons' => 20,
            'noted_signatory_na' => '1',
        ]);
        $request->setContainer($this->app);
        $request->setRedirector($this->app['redirect']);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()
            ->getByName('college.requests.facilities.store'));
        $request->validateResolved();

        $this->assertSame([$facility->id], array_map('intval', $request->validated()['facility_ids']));

        $tooSoon = StoreFacilitiesUtilizationRequest::create('/college/requests/facilities', 'POST', [
            'last_name' => 'User',
            'date_activity' => now()->addDays(29)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Insufficient notice', 100, ' details'),
        ]);
        $tooSoonValidator = Validator::make($tooSoon->all(), $tooSoon->rules());

        $this->assertTrue($tooSoonValidator->fails());
        $this->assertArrayHasKey('date_activity', $tooSoonValidator->errors()->messages());
    }

    public function test_multi_facility_date_range_generates_a_document(): void
    {
        $user = $this->user();
        $facilities = collect(['BUSALIAN HALL', 'E-HUB'])->map(fn (string $name) => Facility::create([
            'name' => $name,
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]));
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $user->id,
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'reserved',
            'payload' => [
                'facility_ids' => $facilities->pluck('id')->all(),
                'date_activity' => '2030-02-10',
                'date_end' => '2030-02-12',
                'time_range' => ['start' => '09:00', 'end' => '11:00'],
                'purpose' => 'Multi-facility PDF test',
            ],
        ]);

        $response = app(FacilitiesFormPdfController::class)->generate($submission);
        $filePath = $response->getFile()->getPathname();

        try {
            $this->assertFileExists($filePath);
            $contents = file_get_contents($filePath);
            $this->assertIsString($contents);
            $this->assertTrue(
                str_starts_with($contents, '%PDF-') || str_starts_with($contents, "PK\x03\x04"),
                'The generated output should be a PDF or the documented DOCX fallback.'
            );

            if (str_starts_with($contents, '%PDF-')) {
                $pdftotext = (new ExecutableFinder())->find('pdftotext');
                if ($pdftotext) {
                    $process = new Process([$pdftotext, $filePath, '-']);
                    $process->mustRun();
                    $contents = $process->getOutput();
                }
            } else {
                $document = new \ZipArchive();
                $this->assertSame(true, $document->open($filePath));
                $contents = $document->getFromName('word/document.xml');
                $document->close();
                $this->assertIsString($contents);
                $contents = html_entity_decode(strip_tags($contents));
            }

            $this->assertStringContainsString('2030-02-10', $contents);
            $this->assertStringContainsString('2030-02-12', $contents);
            $this->assertStringContainsString('BUSALIAN HALL', $contents);
            $this->assertStringContainsString('E-HUB', $contents);
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Multi Facility Test User',
            'last_name' => 'User',
            'email' => 'multi-facility-' . uniqid() . '@example.test',
            'password' => 'test-password',
            'role' => 'college_staff',
        ]);
    }

    private function facility(): Facility
    {
        return Facility::create([
            'name' => 'Test Venue ' . uniqid(),
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
    }

    private function submission(User $user, array $facilityIds, string $date, ?string $dateEnd = null): FormSubmission
    {
        return FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $user->id,
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'pending',
            'payload' => [
                'facility_id' => $facilityIds[0],
                'facility_ids' => $facilityIds,
                'date_activity' => $date,
                'date_end' => $dateEnd,
                'date_request' => now()->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '11:00'],
                'purpose' => 'Multi-facility schedule test',
            ],
        ]);
    }

    private function reservedBooking(User $user, Facility $facility, Carbon $start, Carbon $end): Booking
    {
        $booking = Booking::create([
            'requester_id' => $user->id,
            'start_time' => $start,
            'end_time' => $end,
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'reserved',
            'purpose' => 'Existing reservation',
            'booking_code' => 'EXISTING-' . uniqid(),
        ]);
        $booking->facilities()->attach($facility->id);

        return $booking;
    }

    private function requestValidator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $data['last_name'] ??= 'Test';
        $data['number_of_persons'] ??= 20;
        $request = StoreFacilitiesUtilizationRequest::create('/college/requests/facilities', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        return $validator;
    }
}
