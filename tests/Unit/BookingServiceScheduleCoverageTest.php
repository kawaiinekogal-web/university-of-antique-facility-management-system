<?php

namespace Tests\Unit;

use App\Models\FormSubmission;
use App\Services\BookingService;
use App\Services\NotificationService;
use Tests\TestCase;

class BookingServiceScheduleCoverageTest extends TestCase
{
    public function test_three_schedules_are_not_rejected_as_missing_day_coverage(): void
    {
        $startDay = now()->addDays(40)->startOfDay();
        $submission = new FormSubmission([
            'payload' => [
                'date_activity' => $startDay->toDateString(),
                'date_end' => $startDay->copy()->addDays(2)->toDateString(),
                'daily_schedules' => collect(range(0, 2))
                    ->map(fn (int $offset): array => [
                        'date' => $startDay->copy()->addDays($offset)->toDateString(),
                        'time_range' => ['start' => '09:00', 'end' => '10:00'],
                        'facility_ids' => [],
                    ])
                    ->all(),
            ],
        ]);
        $service = new BookingService(
            \Mockery::mock(NotificationService::class)->shouldIgnoreMissing()
        );

        $this->assertSame(
            'Every event day must have at least one requested facility.',
            $service->createFromSubmission($submission)
        );
    }
}
