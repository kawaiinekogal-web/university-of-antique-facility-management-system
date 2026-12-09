<?php

namespace Tests\Feature;

use App\Mail\GuestRequestStatusUpdate;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\MaintenanceTicket;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TicketLookupTest extends TestCase
{
    use DatabaseTransactions;

    public function test_signed_in_requester_can_look_up_a_booking_by_reference(): void
    {
        $user = $this->user('college_staff', 'CCIS');
        $booking = $this->booking($user, 'college', 'BKG-20261025173245-11-ABC123');
        $orgUser = $this->user('org_staff');
        $orgBooking = $this->booking($orgUser, 'org', 'BKG-20261025173445-11-ORG123');

        $this->actingAs($user)
            ->lookup('/track/ticket?type=BK&code=' . $booking->booking_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('status', 'reserved')
            ->assertJsonPath('code', $booking->booking_code)
            ->assertJsonPath('venue', 'Lookup Test Hall');

        $this->actingAs($orgUser)
            ->lookup('/track/ticket?type=BK&code=' . $orgBooking->booking_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('code', $orgBooking->booking_code);

        auth()->logout();
        $this->lookup('/track/ticket?type=BK&code=' . $booking->booking_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('code', $booking->booking_code)
            ->assertJsonMissingPath('requester_name');
    }

    public function test_maintenance_ticket_status_is_available_without_a_last_name(): void
    {
        $requester = $this->user('college_staff', 'CCIS');
        $ticket = $this->maintenanceTicket($requester);

        $this->lookup('/track/ticket?type=RM&code=' . $ticket->ticket_code)
            ->assertOk()
            ->assertJsonPath('status', 'notified')
            ->assertJsonPath('code', $ticket->ticket_code)
            ->assertJsonMissingPath('requester');
    }

    public function test_booking_lookup_uses_the_booking_code_without_a_last_name(): void
    {
        $requester = $this->user('college_staff', 'CCIS');
        $requester->name = 'María Jo Dela Cruz';
        $requester->last_name = 'Dela Cruz';
        $requester->save();
        $booking = $this->booking($requester, 'college', 'BKG-20261025173545-11-EXPLICIT');

        $this->lookup('/track/ticket?type=BK&code=' . $booking->booking_code)
            ->assertOk()
            ->assertJsonPath('code', $booking->booking_code);
    }

    public function test_unsigned_legacy_facility_lookup_requires_requester_email_not_last_name(): void
    {
        $requester = $this->user('college_staff', 'CCIS');
        $requester->name = 'Dela Cruz Maria Jo';
        $requester->last_name = null;
        $requester->save();
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $requester->id,
            'requester_type' => 'college',
            'requester_unit' => 'CCIS',
            'status' => 'pending',
            'payload' => [
                'requester_name' => $requester->name,
                'requester_last_name' => 'Dela Cruz',
                'date_activity' => now()->addDays(40)->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
            ],
        ]);
        $code = 'FM-' . $submission->created_at->format('Y') . '-' . $submission->id;

        $url = '/track/ticket?type=FM&code=' . $code;

        $this->lookup($url)
            ->assertNotFound();
        $this->lookup($url . '&email=wrong@example.test')
            ->assertNotFound();
        $this->lookup($url . '&email=' . urlencode($requester->email))
            ->assertOk()
            ->assertJsonPath('status', 'pending');
    }

    public function test_guest_can_upload_payment_verify_it_and_get_reserved_by_admin(): void
    {
        Storage::fake('payment_receipts');
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyFacilityTeam')->once();
        $notifications->shouldReceive('notifyBookingCreated')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $guest = $this->user('guest');
        $facility = Facility::create([
            'name' => 'Guest Receipt Test Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $guest->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'approved',
            'payload' => [
                'client_name' => $guest->name,
                'requester_name' => $guest->name,
                'requester_last_name' => 'Requester',
                'facility_name' => 'Lookup Test Hall',
                'facility_ids' => [$facility->id],
                'date_activity' => now()->addDays(40)->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
                'email' => 'guest@example.test',
            ],
            'payment_status' => 'pending_payment',
        ]);
        $uploadUrl = URL::temporarySignedRoute(
            'ticket.payment.upload',
            now()->addMinutes(15),
            ['submission' => $submission->id],
            false
        );

        $upload = $this->postJson($uploadUrl, [
            'payment_attachment' => UploadedFile::fake()->createWithContent(
                'receipt.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n"
            ),
            'payment_method' => 'online',
            'payment_reference' => 'CASH-123',
            'payment_amount' => '8000',
        ])
            ->assertOk()
            ->assertJsonPath('payment_status', 'payment_uploaded');

        $receiptUrl = $upload->json('payment_receipt_url');
        $this->assertNotEmpty($receiptUrl);
        $this->assertSame('cashier', $submission->fresh()->payment_method);
        $this->get($receiptUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $lookup = $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('payment_status', 'payment_uploaded');
        $this->assertNotEmpty($lookup->json('payment_receipt_url'));
        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test') && $mail->event === 'payment_uploaded'
        );

        $admin = $this->user('admin');
        $this->actingAs($admin)
                ->from(route('admin.forms.facilities.show', $submission))
                ->post('/admin/forms/facilities/' . $submission->id . '/set-reservation')
                ->assertSessionHasErrors('status');

            $this->actingAs($admin)
                ->post('/admin/forms/facilities/' . $submission->id . '/verify-payment')
            ->assertRedirect();
        $this->assertSame('payment_verified', $submission->fresh()->payment_status);
        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test')
            && $mail->event === 'payment_verified'
            && $mail->trackingCode === $submission->ticket_code
        );

        $this->actingAs($admin)
            ->post('/admin/forms/facilities/' . $submission->id . '/set-reservation', ['notes' => 'Please arrive early.'])
            ->assertRedirect(route('admin.forms.facilities.index'));
        $this->assertSame('reserved', $submission->fresh()->status);
        $this->assertSame('Please arrive early.', $submission->fresh()->payload['reservation_notes']);
        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test')
            && $mail->event === 'booked'
            && $mail->details['notes'] === 'Please arrive early.'
        );

        $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('status', 'reserved')
            ->assertJsonPath('status_note', 'Please arrive early.');

    }

    public function test_guest_disapproval_requires_a_reason_and_emails_it(): void
    {
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyFormDisapproved')->once();
        $this->app->instance(NotificationService::class, $notifications);
        $guest = $this->user('guest');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $guest->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'pending',
            'payload' => [
                'client_name' => $guest->name,
                'requester_last_name' => 'Requester',
                'email' => 'guest@example.test',
            ],
        ]);
        $admin = $this->user('admin');
        $url = '/admin/forms/facilities/' . $submission->id . '/disapprove';

        $this->actingAs($admin)
            ->from(route('admin.forms.facilities.show', $submission))
            ->post($url)
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post($url, ['reason' => 'The requested date is unavailable.'])
            ->assertRedirect(route('admin.forms.facilities.index'));

        $this->assertSame('disapproved', $submission->fresh()->status);
        $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('status_note', 'The requested date is unavailable.');
        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test')
            && $mail->event === 'disapproved'
            && $mail->details['reason'] === 'The requested date is unavailable.'
        );
    }

    public function test_denied_reservation_requires_a_reason_and_emails_the_guest(): void
    {
        Mail::fake();
        $guest = $this->user('guest');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $guest->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'approved',
            'payment_status' => 'payment_uploaded',
            'payload' => [
                'client_name' => $guest->name,
                'requester_last_name' => 'Requester',
                'email' => 'guest@example.test',
            ],
        ]);
        $admin = $this->user('admin');
        $url = '/admin/forms/facilities/' . $submission->id . '/deny-reservation';

        $this->actingAs($admin)
            ->from(route('admin.forms.facilities.show', $submission))
            ->post($url)
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post($url, ['reason' => 'The venue became unavailable.'])
            ->assertRedirect(route('admin.forms.facilities.index'));

        $this->assertSame('reservation_denied', $submission->fresh()->status);
        $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('status_note', 'The venue became unavailable.');
        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test')
            && $mail->event === 'reservation_denied'
            && $mail->details['reason'] === 'The venue became unavailable.'
        );
    }

    public function test_non_guest_request_lookup_does_not_expose_a_payment_receipt_preview_link(): void
    {
        $requester = $this->user('college_staff', 'CCIS');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $requester->id,
            'requester_type' => 'college',
            'requester_unit' => 'CCIS',
            'status' => 'pending',
            'payment_attachment' => 'receipts/receipt.pdf',
            'payload' => [
                'requester_name' => $requester->name,
                'requester_last_name' => 'Requester',
            ],
        ]);

        $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Requester')
            ->assertOk()
            ->assertJsonPath('payment_receipt_url', null);
    }

    public function test_guest_booking_is_tracked_by_code_without_last_name(): void
    {
        $walkIn = $this->user('guest');
        $walkIn->name = 'Walk-in Guest';
        $walkIn->last_name = null;
        $walkIn->save();
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $walkIn->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'reserved',
            'payload' => ['requester_name' => 'Dela Cruz Maria Jo', 'requester_last_name' => 'Dela Cruz'],
        ]);
        $booking = $this->booking($walkIn, 'guest', 'BKG-20261025173645-11-GUEST2');
        $booking->additional_details = ['form_submission_id' => $submission->id];
        $booking->save();

        $this->lookup('/track/ticket?type=BK&code=' . $booking->booking_code . '&last_name=Dela%20Cruz')
            ->assertOk()
            ->assertJsonPath('code', $booking->booking_code);
    }

    public function test_guest_request_is_approved_without_a_reservation_and_can_upload_payment(): void
    {
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyFormApproved')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $walkIn = $this->user('guest');
        $facility = Facility::create([
            'name' => 'Guest Booking Test Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $walkIn->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'pending',
            'payment_status' => 'not_required',
            'payload' => [
                'requester_name' => 'Maria Jo Dela Cruz',
                'requester_last_name' => 'Dela Cruz',
                'client_name' => 'Maria Jo Dela Cruz',
                'email' => 'guest@example.test',
                'facility_ids' => [$facility->id],
                'date_activity' => now()->addDays(40)->toDateString(),
                'date_request' => now()->toDateTimeString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
                'purpose' => 'Successful guest booking test',
            ],
        ]);
        $admin = $this->user('admin');

        $this->actingAs($admin)
            ->post('/admin/forms/facilities/' . $submission->id . '/guest-pricing', [
                'venue_rates' => [$facility->id => '1250.00'],
            ])
            ->assertRedirect();
        $this->assertSame(1250.0, $submission->fresh()->rentalQuote()['rows'][0]['rate']);
        $this->actingAs($admin)
            ->get(route('admin.forms.facilities.guest-pdf', $submission))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="Guest-Facilities-Form-' . $submission->ticket_code . '.pdf"');

        $this->actingAs($admin)
            ->post('/admin/forms/facilities/' . $submission->id . '/approve')
            ->assertSessionHasErrors('pricing_confirmed');
        $this->assertSame('pending', $submission->fresh()->status);

        $this->actingAs($admin)
            ->post('/admin/forms/facilities/' . $submission->id . '/approve', ['pricing_confirmed' => '1'])
            ->assertRedirect(route('admin.forms.facilities.index'));

        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame('pending_payment', $submission->fresh()->payment_status);
        $this->assertNotEmpty($submission->fresh()->payload['guest_pricing']['confirmed_at']);
        $this->assertSame(0, Booking::where('requester_id', $walkIn->id)->count());

        $tracker = $this->lookup('/track/ticket?type=FM&code=' . $submission->ticket_code . '&last_name=Dela%20Cruz')
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('payment_status', 'pending_payment')
            ->assertJsonPath('can_download_pdf', true)
            ->assertJsonPath('can_upload_payment', true)
            ->assertJsonPath('amount_due', 1250);
        $this->assertNotEmpty($tracker->json('pdf_url'));
        $this->assertNotEmpty($tracker->json('payment_upload_url'));
        $guestPdf = $this->get($tracker->json('pdf_url'));
        $guestPdf->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="Guest-Facilities-Form-' . $submission->ticket_code . '.pdf"');

        Mail::assertSent(GuestRequestStatusUpdate::class, fn (GuestRequestStatusUpdate $mail) =>
            $mail->hasTo('guest@example.test')
            && $mail->event === 'approved'
            && str_contains($mail->render(), 'Your request was approved')
            && str_contains($mail->render(), 'cashier receipt image or PDF')
        );
    }

    public function test_college_request_can_be_approved_booked_and_tracked_without_sign_in(): void
    {
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyFormSubmitted')->once();
        $notifications->shouldReceive('notifyFacilityTeam')->once();
        $notifications->shouldReceive('notifyBookingCreated')->once();
        $notifications->shouldReceive('notifyFormApproved')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $collegeUser = $this->user('college_staff', 'CCIS');
        $collegeUser->name = 'Maria Jo Dela Cruz';
        $collegeUser->last_name = 'Dela Cruz';
        $collegeUser->save();
        $facility = Facility::create([
            'name' => 'College Booking Test Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        $this->actingAs($collegeUser)
            ->post('/college/requests/facilities', [
                'date_activity' => now()->addDays(40)->toDateString(),
                'start_time' => '13:00',
                'end_time' => '14:00',
                'facility_ids' => [$facility->id],
                'purpose' => 'Successful college booking test',
                'number_of_persons' => 40,
                'noted_signatory_na' => '1',
            ])
            ->assertRedirect(route('college.dashboard'));

        $submission = FormSubmission::where('requester_id', $collegeUser->id)
            ->where('type', 'facilities_utilization')
            ->latest('id')
            ->firstOrFail();
        $this->assertArrayNotHasKey('requester_last_name', $submission->payload);
        $this->assertSame('pending', $submission->status);

        $admin = $this->user('admin');
        $this->actingAs($admin)
            ->post('/admin/forms/facilities/' . $submission->id . '/approve')
            ->assertRedirect(route('admin.forms.facilities.index'));

        $booking = Booking::where('requester_id', $collegeUser->id)->firstOrFail();
        $this->assertSame('reserved', $submission->fresh()->status);
        $this->assertSame('reserved', $booking->status);

        auth()->logout();
        $this->lookup('/track/ticket?type=BK&code=' . $booking->booking_code . '&last_name=Dela%20Cruz')
            ->assertOk()
            ->assertJsonPath('code', $booking->booking_code)
            ->assertJsonPath('status', 'reserved')
            ->assertJsonMissingPath('requester_name');
    }

    public function test_guest_booking_lookup_does_not_require_the_requesters_last_name(): void
    {
        $guest = $this->user('guest');
        $booking = $this->booking($guest, 'guest', 'BKG-20261025173345-11-GUEST1');
        $url = '/track/ticket?type=BK&code=' . $booking->booking_code;

        $this->lookup($url)
            ->assertOk()
            ->assertJsonPath('code', $booking->booking_code);
    }

    public function test_public_guest_request_does_not_require_a_separately_entered_tracking_last_name(): void
    {
        $this->post('/request-facility', [])
            ->assertSessionDoesntHaveErrors('last_name');
    }

    public function test_unsigned_legacy_college_lookup_requires_requester_email(): void
    {
        $collegeUser = $this->user('college_staff', 'CCIS');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $collegeUser->id,
            'requester_type' => 'college',
            'requester_unit' => 'CCIS',
            'status' => 'pending',
            'payload' => [
                'requester_name' => $collegeUser->name,
                'date_activity' => now()->addDays(40)->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
                'facility_name' => 'Lookup Test Hall',
            ],
            'payment_status' => 'not_required',
        ]);
        $code = 'FM-' . $submission->created_at->format('Y') . '-' . $submission->id;

        $url = '/track/ticket?type=FM&code=' . $code;
        $this->lookup($url)
            ->assertNotFound();

        $this->lookup($url . '&email=' . urlencode($collegeUser->email))
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('can_download_pdf', false);
    }

    public function test_guest_facility_lookup_accepts_random_codes_and_email_verified_legacy_codes(): void
    {
        $guest = $this->user('guest');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $guest->id,
            'requester_type' => 'guest',
            'requester_unit' => $guest->organization_name,
            'status' => 'pending',
            'payload' => [
                'requester_name' => $guest->name,
                'email' => $guest->email,
                'date_activity' => now()->addDays(40)->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
                'facility_name' => 'Lookup Test Hall',
            ],
            'payment_status' => 'not_required',
        ]);
        $code = $submission->ticket_code;
        $lookup = ['type' => 'FM', 'code' => $code];
        $this->actingAs($guest)
            ->postJson('/track/ticket', $lookup)
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('code', $code);

        $tamperedCode = substr($code, 0, -1) . ($code[-1] === '0' ? '1' : '0');
        $this->postJson('/track/ticket', ['type' => 'FM', 'code' => $tamperedCode])
            ->assertNotFound();

        $legacyCode = 'FM-' . $submission->created_at->format('Y') . '-' . str_pad((string) $submission->id, 5, '0', STR_PAD_LEFT);
        $this->postJson('/track/ticket', ['type' => 'FM', 'code' => $legacyCode])
            ->assertNotFound();
        $this->postJson('/track/ticket', ['type' => 'FM', 'code' => $legacyCode, 'email' => $guest->email])
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('code', $legacyCode);
    }

    public function test_unsigned_legacy_guest_lookup_does_not_fall_back_to_shared_requester_email(): void
    {
        $walkIn = $this->user('guest');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $walkIn->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Community Partner',
            'status' => 'pending',
            'payload' => ['requester_name' => 'Guest Requester'],
        ]);
        $code = 'FM-' . $submission->created_at->format('Y') . '-' . $submission->id;

        $this->postJson('/track/ticket', [
            'type' => 'FM',
            'code' => $code,
            'email' => $walkIn->email,
        ])->assertNotFound();
    }

    public function test_signed_legacy_facility_code_does_not_require_requester_email(): void
    {
        $requester = $this->user('college_staff', 'CCIS');
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $requester->id,
            'requester_type' => 'college',
            'requester_unit' => 'CCIS',
            'status' => 'pending',
            'payload' => ['requester_name' => $requester->name],
        ]);
        $payload = $submission->payload;
        unset($payload['tracking_code']);
        $submission->payload = $payload;
        $submission->save();
        $code = $submission->ticket_code;

        $this->lookup('/track/ticket?type=FM&code=' . $code)
            ->assertOk()
            ->assertJsonPath('code', $code);
    }

    public function test_tracker_lookup_does_not_accept_credentials_in_get_urls(): void
    {
        $this->getJson('/track/ticket?type=BK&code=BKG-20261025173345-11-GUEST1&last_name=Requester')
            ->assertMethodNotAllowed();
    }

    private function lookup(string $url)
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $data);

        return $this->postJson('/track/ticket', $data);
    }

    private function user(string $role, ?string $college = null): User
    {
        return User::create([
            'name' => 'Taylor Requester',
            'last_name' => null,
            'email' => uniqid('tracker-', true) . '@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'college_name' => $college,
            'organization_name' => null,
        ]);
    }

    private function booking(User $requester, string $requesterType, string $code): Booking
    {
        $facility = Facility::create([
            'name' => 'Lookup Test Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $booking = Booking::create([
            'requester_id' => $requester->id,
            'start_time' => now()->addDays(40),
            'end_time' => now()->addDays(40)->addHour(),
            'requester_type' => $requesterType,
            'requester_unit' => $requester->college_name,
            'status' => 'reserved',
            'purpose' => 'Test reservation',
            'booking_code' => $code,
        ]);
        $booking->facilities()->sync([$facility->id]);

        return $booking;
    }

    private function maintenanceTicket(User $requester): MaintenanceTicket
    {
        $facility = Facility::create([
            'name' => 'Lookup Test Workshop',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        return MaintenanceTicket::create([
            'facility_id' => $facility->id,
            'requester_id' => $requester->id,
            'request_method' => 'system',
            'status' => 'notified',
            'issue_description' => 'Test maintenance issue',
            'ticket_code' => 'RM-20261025-TEST01',
            'subject' => 'Test maintenance request',
            'requested_at' => now(),
        ]);
    }
}
