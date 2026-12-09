<?php

namespace Tests\Unit;

use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use Closure;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DailyVenueUniquenessTest extends TestCase
{
    public function test_daily_venue_ids_may_repeat_across_days_but_not_within_a_day(): void
    {
        $data = [
            'date_activity' => '2027-01-15',
            'date_end' => '2027-01-17',
            'daily_schedules' => [
                ['facility_ids' => ['4']],
                ['facility_ids' => ['4']],
                ['facility_ids' => ['4']],
            ],
        ];
        $request = StoreFacilitiesUtilizationRequest::create('/public/request', 'POST', $data);
        $rules = $request->rules();
        $dailyVenueRules = $rules['daily_schedules.*.facility_ids'];
        $uniquenessRule = collect($dailyVenueRules)->first(fn ($rule) => $rule instanceof Closure);

        $this->assertInstanceOf(Closure::class, $uniquenessRule);

        $validationRules = [
            'daily_schedules.*.facility_ids' => ['required', 'array', 'min:1', $uniquenessRule],
            'daily_schedules.*.facility_ids.*' => array_values(array_filter(
                $rules['daily_schedules.*.facility_ids.*'],
                fn ($rule) => $rule !== 'exists:facilities,id'
            )),
        ];

        $reusedVenue = Validator::make($data, $validationRules);
        $this->assertFalse($reusedVenue->fails(), $reusedVenue->errors()->toJson());

        $data['daily_schedules'][1]['facility_ids'][] = '4';
        $duplicateVenue = Validator::make($data, $validationRules);
        $this->assertTrue($duplicateVenue->fails());
        $this->assertSame(
            'A venue may only be selected once per day.',
            $duplicateVenue->errors()->first('daily_schedules.1.facility_ids')
        );
    }
}
