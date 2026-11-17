<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentReceiptController extends Controller
{
    public function show(FormSubmission $submission): StreamedResponse
    {
        $this->authorizeDownload($submission);
        abort_unless($submission->payment_attachment, 404);

        return $this->respond($submission->payment_attachment, 'payment_attachments/', 'inline');
    }

    public function showFromTracker(FormSubmission $submission): StreamedResponse
    {
        abort_unless(
            $submission->type === 'facilities_utilization'
                && $submission->requester_type === 'guest'
                && $submission->payment_attachment,
            404
        );

        return $this->respond($submission->payment_attachment, 'payment_attachments/', 'inline');
    }

    public function attachment(FormSubmission $submission, int $index): StreamedResponse
    {
        $this->authorizeDownload($submission);

        $path = $submission->payload['attachments'][$index] ?? null;
        abort_unless(is_string($path), 404);

        return $this->respond($path, 'attachments/');
    }

    private function authorizeDownload(FormSubmission $submission): void
    {
        abort_unless($submission->type === 'facilities_utilization', 404);

        $user = auth()->user();
        $isAdmin = $user?->managesFacilities() ?? false;
        $isRequester = $user && (int) $submission->requester_id === (int) $user->id;
        $publicTicketIds = array_map('intval', session('public_ticket_ids', []));
        $isPublicRequester = in_array((int) $submission->id, $publicTicketIds, true);

        abort_unless($isAdmin || $isRequester || $isPublicRequester, 404);
    }

    private function respond(string $path, string $legacyPrefix, string $disposition = 'attachment'): StreamedResponse
    {
        $disk = Storage::disk('payment_receipts');

        if (! $disk->exists($path)) {
            abort_unless(str_starts_with($path, $legacyPrefix) && ! str_contains($path, '..'), 404);
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => 'sandbox',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }
}
