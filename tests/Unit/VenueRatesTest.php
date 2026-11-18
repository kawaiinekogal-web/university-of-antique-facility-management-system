<?php

namespace Tests\Unit;

use App\Support\VenueRates;
use Tests\TestCase;

class VenueRatesTest extends TestCase
{
    public function test_public_listings_hide_classrooms_and_open_space_without_removing_rate_data(): void
    {
        $names = array_column(VenueRates::publicListings(), 'name');

        $this->assertNotContains('Class Room/s', $names);
        $this->assertNotContains('Open Space', $names);
        $this->assertContains('Track Oval', $names);
        $this->assertNotNull(VenueRates::find('Class Room/s'));
        $this->assertNotNull(VenueRates::find('Open Space'));
    }
}
