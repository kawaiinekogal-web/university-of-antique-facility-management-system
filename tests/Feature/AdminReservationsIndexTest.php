<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminReservationsIndexTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_all_reservations_includes_legacy_booking_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $requester = User::factory()->create(['role' => 'college_staff']);

        foreach (['reserved', 'booked', 'accepted', 'denied'] as $index => $status) {
            Booking::create([
                'requester_id' => $requester->id,
                'start_time' => now()->addDays(30 + $index),
                'end_time' => now()->addDays(30 + $index)->addHour(),
                'requester_type' => 'college',
                'requester_unit' => 'CCIS',
                'status' => $status,
                'request_method' => 'online_form',
                'purpose' => 'Reservation with ' . $status . ' status',
                'booking_code' => 'STATUS-' . strtoupper($status),
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.bookings.index'));

        $response->assertOk();
        foreach (['STATUS-RESERVED', 'STATUS-BOOKED', 'STATUS-ACCEPTED', 'STATUS-DENIED'] as $bookingCode) {
            $response->assertSee($bookingCode);
        }
    }
}
