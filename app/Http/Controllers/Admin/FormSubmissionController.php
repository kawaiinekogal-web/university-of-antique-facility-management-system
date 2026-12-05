<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Facility;
use App\Models\User;

use App\Services\BookingService;
use App\Services\GuestRequestEmailService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;


class FormSubmissionController extends Controller
{ 
    public function __construct(
        protected BookingService $bookingService,
        protected NotificationService $notifications,
        protected GuestRequestEmailService $guestRequestEmails
    ) {}

    /**
     * List facilities utilization form submissions with filtering and search.
     */
    public function index(Request $request)
    {
        $query = FormSubmission::with('requester')
            ->where('type', 'facilities_utilization');

        // Filter by status
        if ($request->filled('status')) {
            if ($request->input('status') === 'pending_payment') {
                $query->where(function ($query) {
                    $query->where('status', 'pending_payment')
                        ->orWhere(function ($query) {
                            $query->where('status', 'approved')
                            ->whereIn('payment_status', ['pending_payment', 'payment_uploaded']);
                        });
                });
            } else {
                $query->where('status', $request->input('status'));
            }
        }

        // Filter by facility
        if ($request->filled('facility_id')) {
            $facilityId = $request->input('facility_id');
            $query->where(function ($query) use ($facilityId) {
                $query->whereJsonContains('payload->facility_ids', (int) $facilityId)
                    ->orWhereJsonContains('payload->facility_id', (int) $facilityId);
            });
        }

        // Filter by month (date_activity is stored as YYYY-MM-DD in payload)
        // JSON_UNQUOTE: JSON_EXTRACT alone returns "2026-12-05" with its quotes, so the prefix match never hit
        if (preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))) {
            $query->whereRaw('JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.date_activity\')) LIKE ?', [$request->input('month') . '%']);
        }

        // Search by short, signed, or legacy ticket code, or by control number
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $shortCode = FormSubmission::normalizeShortTicketCode($search);
            $ticketCode = FormSubmission::ticketCodeParts(strtoupper(preg_replace('/\s+/', '', $search)));
            if ($shortCode) {
                $query->where(function ($query) use ($shortCode) {
                    $query->where('payload->tracking_code', $shortCode);
                    if (Schema::hasColumn('form_submissions', 'tracking_code')) {
                        $query->orWhere('tracking_code', $shortCode);
                    }
                });
            } elseif ($ticketCode) {
                $query->whereKey($ticketCode['id'])->whereYear('created_at', (int) $ticketCode['year']);
            } else {
                $query->whereRaw('JSON_EXTRACT(payload, \'$.control_no\') LIKE ?', ['%' . $search . '%']);
            }
        }

        // Sort: control number A-Z (pending requests first without control no), then by date
        // Requests that still need a decision come first (pending, then payment to verify), then the rest; newest first in each group
        $submissions = $query->orderByRaw("CASE WHEN status = 'approved' AND payment_status = 'payment_uploaded' THEN 1 ELSE CASE status WHEN 'pending' THEN 0 WHEN 'pending_payment' THEN 1 WHEN 'approved' THEN 2 WHEN 'reserved' THEN 3 WHEN 'reservation_denied' THEN 4 WHEN 'disapproved' THEN 5 WHEN 'cancelled' THEN 6 ELSE 7 END END")
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        // Get available facilities for filter dropdown
        $facilities = Facility::where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('admin.forms.facilities_index', compact('submissions', 'facilities'));
    }

    /**
     * Show a single submission.
     */
    public function show(FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        $payload = $submission->payload ?? [];
        $facilityIds = $payload['facility_ids'] ?? (isset($payload['facility_id']) ? [$payload['facility_id']] : []);
        $facilityById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
        $facilities = collect($facilityIds)->map(fn ($id) => $facilityById->get($id))->filter()->values();
        $facility = $facilities->first();
        $quote = $submission->requester_type === 'guest' ? $submission->rentalQuote() : null;

        return view('admin.forms.facilities_show', compact('submission', 'payload', 'facility', 'facilities', 'quote'));
    }

    public function updateGuestPricing(Request $request, FormSubmission $submission)
    {
        abort_unless($submission->type === 'facilities_utilization' && $submission->requester_type === 'guest', 404);
        abort_unless(
            $submission->status === 'pending'
                || ($submission->status === 'pending_payment' && $submission->payment_status === 'payment_verified'),
            403
        );

        $validated = $request->validate([
            'venue_rates' => ['required', 'array', 'min:1'],
            'venue_rates.*' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
        ]);

        $payload = $submission->payload ?? [];
        $facilityIds = $payload['facility_ids'] ?? (isset($payload['facility_id']) ? [$payload['facility_id']] : []);
        $expectedIds = collect($facilityIds)->map(fn ($id) => (string) (int) $id)->unique()->sort()->values()->all();
        $submittedIds = collect(array_keys($validated['venue_rates']))->map('strval')->sort()->values()->all();
        if ($expectedIds === [] || $submittedIds !== $expectedIds) {
            return back()->withErrors(['venue_rates' => 'Enter a rate for every requested venue and no others.'])->withInput();
        }

        $rates = [];
        foreach ($validated['venue_rates'] as $facilityId => $rate) {
            $rates[(string) $facilityId] = round((float) $rate, 2);
        }
        $guestPricing = is_array($payload['guest_pricing'] ?? null) ? $payload['guest_pricing'] : [];
        $payload['guest_pricing'] = array_merge($guestPricing, ['rates' => $rates]);
        $submission->payload = $payload;
        $submission->save();

        return back()->with('status', 'Venue rates saved. Review the updated total and guest form before approving.');
    }

    /**
     * Approve a submission (GSU side).
     */
    public function approve(Request $request, FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        if (!in_array($submission->status, ['pending', 'pending_payment'], true)) {
            return back()->withErrors(['status' => 'This request can no longer be approved.']);
        }

        // Check if payment is required and uploaded but not verified
        if ($submission->payment_status === 'payment_uploaded') {
            return back()->withErrors(['status' => 'Please verify the payment attachment before approving this request.']);
        }

        if ($submission->requester_type === 'guest') {
            if (! $request->boolean('pricing_confirmed')) {
                return back()->withErrors(['pricing_confirmed' => 'Confirm the guest pricing before approving this request.']);
            }

            $quote = $submission->rentalQuote();
            if (! $quote['complete'] || $quote['rows'] === []) {
                return back()->withErrors(['pricing_confirmed' => 'Set a valid rate for every requested venue before approving this request.']);
            }
        }

        $booking = null;
        if ($submission->requester_type !== 'guest') {
            // Account requests retain the existing approve-and-reserve flow.
            $result = $this->bookingService->createFromSubmission($submission);
            if (is_string($result)) {
                return redirect()->route('admin.forms.facilities.index')
                    ->with('error', 'Request remains pending because a reservation could not be created: ' . $result);
            }
            $booking = $result;
        }

        $payload = $submission->payload ?? [];

        if ($booking && empty($payload['control_no'])) {
            $timestamp = now()->format('YmdHis');
            $randomDigit = rand(0, 9);
            $payload['control_no'] = "BKG-{$timestamp}-{$randomDigit}";
        }

        $payload['approved_datetime'] = now()->format('M d, Y h:i A');
        if ($submission->requester_type === 'guest') {
            $payload['guest_pricing']['confirmed_at'] = now()->format('M d, Y h:i A');
            $payload['guest_pricing']['confirmed_by'] = $request->user()?->id;
        }
        $submission->payload = $payload;
        if ($submission->requester_type === 'guest') {
            $submission->status = 'approved';
            if (in_array($submission->payment_status, [null, 'not_required'], true)) {
                $submission->payment_status = 'pending_payment';
            }
        }
        $submission->save();
        $this->guestRequestEmails->sendSubmissionUpdate(
            $submission,
            'approved',
            $booking ? [
                'booking_code' => $booking->booking_code,
                'booking_date' => $booking->start_time?->format('D, M j, Y'),
                'booking_time' => $booking->start_time && $booking->end_time
                    ? $booking->start_time->format('g:i A') . ' - ' . $booking->end_time->format('g:i A')
                    : null,
            ] : ['payment_status' => $submission->payment_status]
        );

        if ($submission->requester) {
            $this->notifications->notifyFormApproved($submission->requester_id, $submission->id);
        }

        return redirect()->route('admin.forms.facilities.index')
            ->with('status', $booking
                ? "Request approved and reservation created (Code: {$booking->booking_code}). It will now appear on the calendar."
                : ($submission->payment_status === 'payment_verified'
                    ? 'Request approved. Payment is verified; the request is not reserved yet.'
                    : 'Request approved. It is not reserved yet; the guest can now submit payment details.'));
    }

    /**
     * Disapprove a submission.
     */
    public function disapprove(Request $request, FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        if (!in_array($submission->status, ['pending', 'pending_payment'], true)) {
            return back()->withErrors(['status' => 'This request can no longer be disapproved.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (trim($validated['reason']) === '') {
            return back()->withErrors(['reason' => 'Please provide a reason for disapproving this request.'])->withInput();
        }

        $payload = $submission->payload ?? [];
        $payload['disapproval_reason'] = trim($validated['reason']);
        $payload['disapproved_datetime'] = now()->format('M d, Y h:i A');
        $submission->payload = $payload;
        $submission->status = 'disapproved';
        $submission->save();
        $this->guestRequestEmails->sendSubmissionUpdate($submission, 'disapproved', [
            'reason' => $payload['disapproval_reason'],
        ]);

        if ($submission->requester) {
            $this->notifications->notifyFormDisapproved($submission->requester_id, $submission->id, $payload['disapproval_reason']);
        }


        return redirect()->route('admin.forms.facilities.index')
            ->with('status', 'Request disapproved and the reason was saved.');
    }

    /**
     * Convert an approved facilities form into a Reservation.
     *
     * This enforces:
     * - Only approved submissions are allowed.
     * - Facility must not be unavailable/maintenance.
     * - No overlapping reserved bookings for the same facility & time.
     */
    public function setReservation(Request $request, FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        if ($submission->status !== 'approved') {
            return back()->withErrors(['status' => 'Only approved requests can be converted to reservations.']);
        }

        if ($submission->requester_type === 'guest' && $submission->payment_status !== 'payment_verified') {
            return back()->withErrors(['status' => 'Verify the guest payment receipt before reserving this request.']);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $notes = trim((string) ($validated['notes'] ?? ''));

        $result = $this->bookingService->createFromSubmission($submission);

        if (is_string($result)) {
            return back()->withErrors(['status' => $result]);
        }

        $booking = $result;
        if ($notes !== '') {
            $payload = $submission->fresh()->payload ?? [];
            $payload['reservation_notes'] = $notes;
            $submission->payload = $payload;
            $submission->save();
        }
        $this->guestRequestEmails->sendSubmissionUpdate($submission, 'booked', [
            'booking_code' => $booking->booking_code,
            'booking_date' => $booking->start_time?->format('D, M j, Y'),
            'booking_time' => $booking->start_time && $booking->end_time
                ? $booking->start_time->format('g:i A') . ' - ' . $booking->end_time->format('g:i A')
                : null,
            'notes' => $notes ?: null,
        ]);

        return redirect()->route('admin.forms.facilities.index')
            ->with('status', "Reservation created (Code: {$booking->booking_code}) and request marked as reserved.");
    }

    public function denyReservation(Request $request, FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        if (
            $submission->requester_type !== 'guest'
            || $submission->status !== 'approved'
            || ! in_array($submission->payment_status, ['payment_uploaded', 'payment_verified'], true)
        ) {
            return back()->withErrors(['status' => 'Only an approved guest request with submitted payment details can be declined for reservation.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $reason = trim($validated['reason']);
        if ($reason === '') {
            return back()->withErrors(['reason' => 'Please provide a reason for declining the reservation.'])->withInput();
        }

        $payload = $submission->payload ?? [];
        $payload['reservation_denial_reason'] = $reason;
        $payload['reservation_denied_datetime'] = now()->format('M d, Y h:i A');
        $submission->payload = $payload;
        $submission->status = 'reservation_denied';
        $submission->save();

        $this->guestRequestEmails->sendSubmissionUpdate($submission, 'reservation_denied', ['reason' => $reason]);

        return redirect()->route('admin.forms.facilities.index')
            ->with('status', 'Reservation declined and the reason was emailed to the guest.');
    }

    /**
     * Verify the cashier receipt uploaded by the guest.
     */
    public function verifyPayment(FormSubmission $submission)
    {
        if ($submission->type !== 'facilities_utilization') {
            abort(404);
        }

        if ($submission->payment_status !== 'payment_uploaded') {
            return back()->withErrors(['status' => 'No payment to verify.']);
        }

        $submission->markPaymentVerified();
        $this->guestRequestEmails->sendSubmissionUpdate($submission, 'payment_verified');

        return back()->with('status', 'Payment verified. The guest has been notified; the request is ready for the reservation decision.');
    }

}