<?php

namespace Tests\Unit;

use App\Models\Facility;
use Tests\TestCase;

class FacilityRentalAvailabilityTest extends TestCase
{
    public function test_open_areas_and_classrooms_are_not_rental_venues(): void
    {
        foreach (['Open Area', 'OPEN-AREA', 'Open Space', 'OPEN-SPACE', 'Classroom 1', 'Classrooms'] as $name) {
            $facility = new Facility(['name' => $name]);

            $this->assertFalse($facility->isAvailableForRental(), $name);
        }
    }

    public function test_other_venues_remain_available_for_rental(): void
    {
        $facility = new Facility(['name' => 'BUSALIAN HALL']);

        $this->assertTrue($facility->isAvailableForRental());
    }
}
