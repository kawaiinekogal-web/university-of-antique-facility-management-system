<?php

namespace Tests\Unit;

use App\Http\Controllers\RequestTicketController;
use App\Models\FormSubmission;
use Tests\TestCase;

class RequestTicketPdfGenerationTest extends TestCase
{
    public function test_ticket_download_returns_pdf_and_ticket_view_links_to_signed_pdf_route(): void
    {
        $submission = new FormSubmission([
            'type' => 'facilities_utilization',
            'status' => 'pending',
            'payload' => [
                'tracking_code' => 'ABCDEFGH',
                'facility_name' => 'BUSALIAN HALL',
                'date_activity' => now()->addDays(30)->toDateString(),
                'time_range' => ['start' => '09:00', 'end' => '10:00'],
                'purpose' => 'Automated ticket PDF test',
            ],
        ]);
        $submission->setAttribute('id', 123);
        $submission->setAttribute('created_at', now());

        $response = app(RequestTicketController::class)->download($submission);

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $html = view('layouts.partials.request-ticket', ['submission' => $submission])->render();
        $this->assertStringContainsString('request-ticket/123/download', $html);
        $this->assertStringContainsString('signature=', $html);
        $this->assertStringContainsString('download', $html);
        $this->assertStringNotContainsString('text/html', $html);
    }
}
