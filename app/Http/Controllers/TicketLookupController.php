<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FormSubmission;
use App\Models\MaintenanceTicket;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Services\GuestRequestEmailService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\URL;

/**
 * Public "Track a request" lookup used by the landing page.
 *
 * Public status lookup. New facility tracking codes are short random codes;
 * previous signed codes remain accepted, and unsigned sequential codes require the request email.
 */
class TicketLookupController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $type = strtoupper((string) $request->input('type', 'FM'));
        $code = strtoupper(preg_replace('/\s+/', '', (string) $request->input('code', '')));
        $notFound = response()->json(['status' => 'notfound'], 404);

        if ($type === 'RM') {
            return $this->repairTicket($code) ?? $notFound;
        }
        if ($type === 'BK') {
            return $this->booking($code) ?? $notFound;
        }
        if ($type !== 'FM') {
            return $notFound;
        }

        $query = FormSubmission::with('requester')->where('type', 'facilities_utilization');
        $shortCode = FormSubmission::normalizeShortTicketCode($code);
        $requiresEmailVerification = false;
        if ($shortCode) {
            $query->where(function ($query) use ($shortCode) {
                $query->where('payload->tracking_code', $shortCode);
                if (Schema::hasColumn('form_submissions', 'tracking_code')) {
                    $query->orWhere('tracking_code', $shortCode);
                }
            });
            $submission = $query->first();
        } else {
            $ticketCode = FormSubmission::ticketCodeParts($code);
            if (! $ticketCode) {
                return $notFound;
            }

            $requiresEmailVerification = ! $ticketCode['signed'];
            $submission = $query->find($ticketCode['id']);
            if ($submission && $submission->created_at?->format('Y') !== $ticketCode['year']) {
                $submission = null;
            }
        }

        if (! $submission) {
            return $notFound;
        }

        $payload = $submission->payload ?? [];
        if ($requiresEmailVerification && ! $this->matchesRequesterEmail($request, $submission, $payload)) {
            return $notFound;
        }

        // GSU reschedules the booking, not the request: report its new schedule with the same approved actions.
        $rescheduled = Booking::with('facilities')
            ->where('additional_details->form_submission_id', $submission->id)
            ->where('status', 'rescheduled')
            ->orderBy('start_time')
            ->first();

        $isGuestRequest = $submission->requester_type === 'guest';
        $approved = $isGuestRequest && in_array($submission->status, ['approved', 'reserved'], true);
        $canUploadPayment = $submission->status === 'approved' && $submission->requester_type === 'guest'
            && in_array($submission->payment_status, ['pending_payment', 'not_required'], true);
        // Same venue total as the approved application PDF; withheld when any venue's rate is set by GSU
        $quote = $approved ? $submission->rentalQuote() : null;
        $amountDue = $quote && $quote['complete'] && $quote['total'] > 0 ? round($quote['total'], 2) : null;
        $dailySchedules = $submission->dailyScheduleSummaries();

        return response()->json([
            'status' => $rescheduled ? 'rescheduled' : $submission->status,
            'code'   => $submission->ticket_code,
            'status_note' => match ($submission->status) {
                'disapproved' => $payload['disapproval_reason'] ?? null,
                'reservation_denied' => $payload['reservation_denial_reason'] ?? null,
                'reserved' => $payload['reservation_notes'] ?? null,
                default => null,
            },
            'venue'  => $rescheduled
                ? ($rescheduled->facilities->pluck('name')->join(', ') ?: null)
                : (collect($payload['facility_names'] ?? [$payload['facility_name'] ?? ($payload['facility_name_custom'] ?? null)])
                    ->filter()
                    ->unique()
                    ->join(', ') ?: null),
            'date'   => $rescheduled
                ? $rescheduled->start_time?->format('D, M j, Y')
                : $this->dateLabel($payload['date_activity'] ?? null, $payload['date_end'] ?? null),
            'time'   => $rescheduled && $rescheduled->start_time && $rescheduled->end_time
                ? $rescheduled->start_time->format('g:i A') . ' – ' . $rescheduled->end_time->format('g:i A')
                : ($dailySchedules ? 'Varies by day' : $this->timeLabel($payload['time_range'] ?? [])),
            'daily_schedules' => $rescheduled ? [] : $dailySchedules,
            'payment_status' => $approved ? ($submission->payment_status ?? 'not_required') : null,
            'amount_due' => $amountDue,
            'can_download_pdf' => $approved,
            'pdf_url' => $approved
                ? URL::temporarySignedRoute('guest.forms.facilities.pdf', now()->addMinutes(30), ['submission' => $submission->id], false)
                : null,
            'can_upload_payment' => $canUploadPayment,
            'payment_upload_url' => $canUploadPayment
                ? URL::temporarySignedRoute('ticket.payment.upload', now()->addMinutes(15), ['submission' => $submission->id], false)
                : null,
            'payment_receipt_url' => $approved && $submission->payment_attachment
                ? $this->paymentReceiptUrl($submission)
                : null,
        ]);
    }

    private function matchesRequesterEmail(Request $request, FormSubmission $submission, array $payload): bool
    {
        $providedEmail = $request->input('email');
        $storedEmail = $payload['requester_email'] ?? $payload['email'] ?? null;
        if ($storedEmail === null && $submission->requester_type !== 'guest') {
            $storedEmail = $submission->requester?->email;
        }
        if (! is_string($providedEmail) || ! is_string($storedEmail)) {
            return false;
        }

        $providedEmail = mb_strtolower(trim($providedEmail));
        $storedEmail = mb_strtolower(trim($storedEmail));

        return $providedEmail !== ''
            && $storedEmail !== ''
            && filter_var($providedEmail, FILTER_VALIDATE_EMAIL) !== false
            && hash_equals($storedEmail, $providedEmail);
    }

    public function uploadPayment(
        Request $request,
        FormSubmission $submission,
        GuestRequestEmailService $guestRequestEmails,
        NotificationService $notifications
    ): JsonResponse
    {
        abort_unless(
            $submission->type === 'facilities_utilization' && $submission->requester_type === 'guest',
            404
        );
        abort_unless($submission->status === 'approved', 403, 'Payment can only be uploaded after approval and before a reservation decision.');
        abort_unless(
            in_array($submission->payment_status, ['pending_payment', 'not_required'], true),
            409,
            'A payment receipt has already been submitted.'
        );

        $validated = $request->validate([
            'payment_attachment' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:10240',
            ],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
        ]);

        $submission->payment_attachment = $validated['payment_attachment']->store('receipts', 'payment_receipts');
        $submission->payment_status = 'payment_uploaded';
        $submission->payment_method = 'cashier';
        $submission->payment_reference = $validated['payment_reference'] ?? null;
        $submission->payment_amount = $validated['payment_amount'] ?? null;
        $submission->save();

        $guestRequestEmails->sendSubmissionUpdate($submission, 'payment_uploaded', [
            'payment_reference' => $submission->payment_reference,
            'payment_amount' => $submission->payment_amount,
        ]);
        $requesterName = trim((string) ($submission->payload['client_name'] ?? $submission->payload['requester_name'] ?? 'Guest'));
        $notifications->notifyFacilityTeam(
            'payment_receipt_uploaded',
            'Guest payment receipt submitted',
            "{$requesterName} submitted cashier payment details for {$submission->ticket_code}.",
            ['submission_id' => $submission->id]
        );

        return response()->json([
            'payment_status' => $submission->payment_status,
            'payment_receipt_url' => $this->paymentReceiptUrl($submission),
            'message' => 'Receipt submitted. GSU has been notified and will verify your payment before making the reservation decision.',
        ]);
    }

    private function paymentReceiptUrl(FormSubmission $submission): string
    {
        return URL::temporarySignedRoute(
            'ticket.payment.receipt',
            now()->addMinutes(30),
            ['submission' => $submission->id],
            false
        );
    }

    private function repairTicket(string $code): ?JsonResponse
    {
        if (! preg_match('/^RM-[A-Z0-9-]{3,40}$/', $code)) {
            return null;
        }

        $ticket = MaintenanceTicket::with(['requester', 'facility'])->where('ticket_code', $code)->first();

        if (! $ticket) {
            return null;
        }
        return response()->json([
            'status'  => $ticket->status,
            'code'    => $ticket->ticket_code,
            'venue'   => $ticket->facility?->name ?? $ticket->facility_other,
            'subject' => $ticket->subject,
            'sent'    => ($ticket->requested_at ?? $ticket->created_at)?->format('M j, Y · g:i A'),
        ]);
    }

    private function booking(string $code): ?JsonResponse
    {
        if (! preg_match('/^BKG-[A-Z0-9-]{10,40}$/', $code)) {
            return null;
        }

        $booking = Booking::with(['requester', 'facilities'])
            ->where('booking_code', $code)
            ->first();

        if (! $booking) {
            return null;
        }

        // A multi-day booking is one row per day (CODE, CODE-D2...): report the whole range, whichever day's code was typed
        $baseCode = preg_replace('/-D\d+$/', '', $booking->booking_code);
        $lastDay = Booking::where('booking_code', 'like', $baseCode . '-D%')->orderByDesc('start_time')->first();
        $firstDay = $lastDay ? Booking::where('booking_code', $baseCode)->first() ?? $booking : $booking;

        return response()->json([
            'status' => $booking->status,
            'code' => $lastDay ? $baseCode : $booking->booking_code,
            'venue' => $booking->facilities->pluck('name')->join(', ') ?: null,
            'purpose' => $booking->purpose,
            'date' => $lastDay
                ? $this->dateLabel($firstDay->start_time?->toDateString(), $lastDay->start_time?->toDateString())
                : $booking->start_time?->format('D, M j, Y'),
            'time' => $booking->start_time && $booking->end_time
                ? $booking->start_time->format('g:i A') . ' – ' . $booking->end_time->format('g:i A')
                : null,
        ]);
    }

    private function dateLabel(?string $start, ?string $end): ?string
    {
        try {
            if (! $start) {
                return null;
            }
            $from = Carbon::parse($start);
            if ($end && Carbon::parse($end)->gt($from)) {
                return $from->format('M j') . ' – ' . Carbon::parse($end)->format('M j, Y');
            }

            return $from->format('D, M j, Y');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function timeLabel(array $range): ?string
    {
        $fmt = function ($t) {
            try {
                return $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $start = $fmt($range['start'] ?? null);
        $end = $fmt($range['end'] ?? null);

        return $start && $end ? $start . ' – ' . $end : ($start ?: null);
    }
}
