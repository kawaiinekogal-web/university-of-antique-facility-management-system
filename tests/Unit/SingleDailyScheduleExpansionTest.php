<?php

namespace Tests\Unit;

use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use ReflectionMethod;
use Tests\TestCase;

class SingleDailyScheduleExpansionTest extends TestCase
{
    public function test_a_single_schedule_is_copied_to_each_day_in_a_multi_day_range(): void
    {
        $request = StoreFacilitiesUtilizationRequest::create('/public/request', 'POST', [
            'date_activity' => '2027-01-15',
            'date_end' => '2027-01-17',
            'daily_schedules' => [
                [
                    'date' => '2027-01-15',
                    'start_time' => '09:00',
                    'end_time' => '17:00',
                    'facility_ids' => ['4'],
                    'venue_equipment' => ['4' => ['qty_sound' => '1']],
                ],
            ],
        ]);

        $prepareForValidation = new ReflectionMethod($request, 'prepareForValidation');
        $prepareForValidation->invoke($request);

        $schedules = $request->input('daily_schedules');
        $this->assertCount(3, $schedules);
        $this->assertSame(['2027-01-15', '2027-01-16', '2027-01-17'], array_column($schedules, 'date'));
        $this->assertSame($schedules[0]['start_time'], $schedules[2]['start_time']);
        $this->assertSame($schedules[0]['facility_ids'], $schedules[2]['facility_ids']);
        $this->assertSame($schedules[0]['venue_equipment'], $schedules[2]['venue_equipment']);
    }
}
