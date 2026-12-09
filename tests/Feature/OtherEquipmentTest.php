<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OtherEquipmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_requestable_catalog_items_are_saved_as_name_and_quantity_snapshots(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $facility = Facility::create([
            'name' => 'Catalog Snapshot Hall', 'location' => 'Test Campus', 'owner_type' => 'gsu',
            'is_active' => true, 'availability_status' => 'available',
        ]);
        $equipment = Equipment::create([
            'name' => 'Portable Projector', 'category' => 'presentation', 'total_quantity' => 0,
            'is_active' => true, 'is_requestable' => true,
        ]);

        $this->withSession([
            'guest_email_verification' => [
                'email' => 'catalog-snapshot@example.test',
                'code' => '123456',
                'expires_at' => now()->addMinutes(10)->timestamp,
            ],
        ])->post('/request-facility', [
            'client_name' => 'Maria Jo', 'last_name' => 'Dela Cruz', 'contact_number' => '0917-123-4567',
            'email' => 'catalog-snapshot@example.test', 'email_verification_code' => '123456', 'organization' => 'Community Partner',
            'noted_signatory_id' => 'custom', 'noted_signatory_custom' => 'Barangay Captain',
            'street_address' => 'Purok 3', 'barangay' => 'Bahuyan', 'city_municipality' => 'Barbaza',
            'province' => 'Antique', 'country' => 'Philippines',
            'date_activity' => now()->addDays(40)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00',
            'facility_ids' => [$facility->id], 'purpose' => str_pad('Community assembly', 100, ' details'), 'number_of_persons' => 50,
            'venue_equipment' => [
                $facility->id => [
                    'qty_flag' => 0, 'qty_sound' => 0, 'qty_led' => 0,
                    'catalog_equipment' => [$equipment->id => 3],
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $payload = FormSubmission::where('payload->email', 'catalog-snapshot@example.test')->firstOrFail()->payload;
        $this->assertSame(
            [['name' => 'Portable Projector', 'qty' => 3]],
            $payload['venue_equipment'][$facility->id]['equipment_others']
        );
        $this->assertSame([['name' => 'Portable Projector', 'qty' => 3]], $payload['equipment_others']);
    }

    public function test_catalog_items_remain_per_venue_on_multi_day_requests(): void
    {
        $user = User::create([
            'name' => 'Catalog Request User',
            'last_name' => 'User',
            'email' => 'catalog-multiday-' . uniqid() . '@example.test',
            'password' => 'test-password',
            'role' => 'org_staff',
            'organization_name' => 'Test Organization',
        ]);
        $facility = Facility::create([
            'name' => 'Multi-day Catalog Hall', 'owner_type' => 'gsu',
            'is_active' => true, 'availability_status' => 'available',
        ]);
        $equipment = Equipment::create([
            'name' => 'Portable Display', 'category' => 'presentation', 'total_quantity' => 0,
            'is_active' => true, 'is_requestable' => true,
        ]);
        $startDate = now()->addDays(40)->toDateString();
        $endDate = now()->addDays(41)->toDateString();
        $venueEquipment = [
            $facility->id => [
                'qty_flag' => 0, 'qty_sound' => 0, 'qty_led' => 0,
                'catalog_equipment' => [$equipment->id => 2],
            ],
        ];

        $this->actingAs($user)->post(route('org.requests.facilities.store'), [
            'date_activity' => $startDate,
            'date_end' => $endDate,
            'daily_schedules' => [
                ['date' => $startDate, 'start_time' => '09:00', 'end_time' => '10:00', 'facility_ids' => [$facility->id], 'venue_equipment' => $venueEquipment],
                ['date' => $endDate, 'start_time' => '09:00', 'end_time' => '10:00', 'facility_ids' => [$facility->id], 'venue_equipment' => $venueEquipment],
            ],
            'purpose' => str_pad('Multi-day catalog equipment request', 100, ' details'),
            'number_of_persons' => 20,
            'noted_signatory_id' => 'na',
        ])->assertSessionHasNoErrors()->assertRedirect(route('org.requests.facilities.index'));

        $payload = FormSubmission::where('requester_id', $user->id)->firstOrFail()->payload;
        foreach ($payload['daily_schedules'] as $schedule) {
            $this->assertSame(
                [['name' => 'Portable Display', 'qty' => 2]],
                $schedule['venue_equipment'][$facility->id]['equipment_others']
            );
        }
    }

    public function test_other_equipment_input_is_cleaned_and_listed_with_the_standard_items(): void
    {
        $others = FormSubmission::otherEquipmentFrom(['other_equipment' => [
            ['name' => '  Extension cord ', 'qty' => '3'],
            ['name' => '', 'qty' => '5'],          // no name: dropped
            ['name' => 'Projector screen'],        // no qty: counts as 1
            'not-a-row',
        ]]);

        $this->assertSame([
            ['name' => 'Extension cord', 'qty' => 3],
            ['name' => 'Projector screen', 'qty' => 1],
        ], $others);

        $items = FormSubmission::equipmentItems([
            'equipment' => ['monobloc_chair' => 20, 'table' => 0],
            'equipment_others' => $others,
        ]);

        $this->assertSame([
            ['label' => 'Monobloc chair', 'qty' => 20],
            ['label' => 'Extension cord', 'qty' => 3],
            ['label' => 'Projector screen', 'qty' => 1],
        ], $items->all());
    }

    public function test_submitted_request_saves_add_item_rows_and_the_legacy_text_box(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $facility = Facility::create(['name' => 'Equipment Save Hall', 'location' => 'Test Campus', 'owner_type' => 'gsu',
            'is_active' => true, 'availability_status' => 'available']);

        $this->withSession([
            'guest_email_verification' => [
                'email' => 'equipment@example.test',
                'code' => '123456',
                'expires_at' => now()->addMinutes(10)->timestamp,
            ],
        ])->post('/request-facility', [
            'client_name' => 'Maria Jo', 'last_name' => 'Dela Cruz', 'contact_number' => '0917-123-4567',
            'email' => 'equipment@example.test', 'email_verification_code' => '123456', 'organization' => 'Community Partner',
            'noted_signatory_id' => 'custom', 'noted_signatory_custom' => 'Barangay Captain',
            'street_address' => 'Purok 3', 'barangay' => 'Bahuyan', 'city_municipality' => 'Barbaza',
            'province' => 'Antique', 'country' => 'Philippines',
            'date_activity' => now()->addDays(40)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00',
            'facility_ids' => [$facility->id], 'purpose' => str_pad('Community assembly', 100, ' details'), 'number_of_persons' => 50,
            'other_equipment' => [['name' => 'Projector screen', 'qty' => 2]],
            'equipment_other' => 'Extension cords',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $payload = FormSubmission::where('payload->email', 'equipment@example.test')->firstOrFail()->payload;
        $this->assertSame([['name' => 'Projector screen', 'qty' => 2], ['name' => 'Extension cords', 'qty' => 1]], $payload['equipment_others']);
        $this->assertSame(['Projector screen', 'Extension cords'], FormSubmission::equipmentItems($payload)->pluck('label')->all());
    }

    public function test_other_equipment_rules_reject_bad_quantities_and_too_many_rows(): void
    {
        $rules = FormSubmission::OTHER_EQUIPMENT_RULES;

        $this->assertFalse(Validator::make(['other_equipment' => [['name' => 'Cord', 'qty' => 2]]], $rules)->fails());
        $this->assertTrue(Validator::make(['other_equipment' => [['name' => 'Cord', 'qty' => 0]]], $rules)->fails());
        $this->assertTrue(Validator::make(['other_equipment' => [['name' => str_repeat('x', 101), 'qty' => 1]]], $rules)->fails());
        $this->assertTrue(Validator::make(['other_equipment' => array_fill(0, 11, ['name' => 'Cord', 'qty' => 1])], $rules)->fails());
    }

    public function test_approved_request_carries_other_equipment_onto_the_booking(): void
    {
        $user = User::create([
            'name' => 'Other Equipment User', 'last_name' => 'User',
            'email' => 'other-equipment-' . uniqid() . '@example.test',
            'password' => 'test-password', 'role' => 'college_staff',
        ]);
        $facility = Facility::create([
            'name' => 'Other Equipment Venue ' . uniqid(), 'owner_type' => 'gsu',
            'is_active' => true, 'availability_status' => 'available',
        ]);
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization', 'requester_id' => $user->id, 'requester_type' => 'college',
            'requester_unit' => 'Test College', 'status' => 'pending',
            'payload' => [
                'facility_id' => $facility->id, 'facility_ids' => [$facility->id],
                'date_activity' => now()->addDays(60)->toDateString(), 'date_request' => now()->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '11:00'], 'purpose' => 'Other equipment test',
                'equipment' => ['monobloc_chair' => 10],
                'equipment_others' => [['name' => 'Extension cord', 'qty' => 3]],
            ],
        ]);

        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyBookingCreated');
        $booking = (new BookingService($notifications))->createFromSubmission($submission);

        $this->assertInstanceOf(Booking::class, $booking);
        $this->assertSame([['name' => 'Extension cord', 'qty' => 3]], $booking->fresh()->additional_details['equipment_others']);
        $this->assertContains('3 × Extension cord', $submission->fresh()->ticketData()['equipment']->all());
    }
}
