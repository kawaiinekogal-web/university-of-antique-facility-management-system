<?php

namespace Tests\Unit;

use App\Models\FormSubmission;
use Tests\TestCase;

class FormSubmissionTicketCodeTest extends TestCase
{
    public function test_ticket_codes_are_signed_and_legacy_codes_remain_valid(): void
    {
        $submission = new FormSubmission();
        $submission->setAttribute('id', 123);

        $ticketCode = $submission->ticket_code;
        $this->assertMatchesRegularExpression('/^FM-\d{4}-00123-[A-F0-9]{20}$/', $ticketCode);
        $this->assertSame($ticketCode, $submission->ticket_code);
        $this->assertSame(
            ['year' => substr($ticketCode, 3, 4), 'id' => 123, 'signed' => true],
            FormSubmission::ticketCodeParts($ticketCode)
        );

        $otherSubmission = new FormSubmission();
        $otherSubmission->setAttribute('id', 124);
        $this->assertNotSame($ticketCode, $otherSubmission->ticket_code);

        $tamperedCode = substr($ticketCode, 0, -1) . ($ticketCode[-1] === '0' ? '1' : '0');
        $this->assertNull(FormSubmission::ticketCodeParts($tamperedCode));
        $this->assertSame(
            ['year' => substr($ticketCode, 3, 4), 'id' => 123, 'signed' => false],
            FormSubmission::ticketCodeParts('FM-' . substr($ticketCode, 3, 4) . '-00123')
        );
    }

    public function test_short_tracker_codes_are_formatted_and_accept_grouped_input(): void
    {
        $submission = new FormSubmission();
        $submission->payload = ['tracking_code' => 'ABCDEFGH'];

        $this->assertSame('FM-ABCD-EFGH', $submission->ticket_code);
        $this->assertSame('ABCDEFGH', FormSubmission::normalizeShortTicketCode('abcd-efgh'));
        $this->assertSame('ABCDEFGH', FormSubmission::normalizeShortTicketCode('FM-ABCD-EFGH'));
        $this->assertSame('ABCDEFGH', FormSubmission::normalizeShortTicketCode('abcdefgh'));
        $this->assertNull(FormSubmission::normalizeShortTicketCode('FM-2026-00123'));
    }
}
