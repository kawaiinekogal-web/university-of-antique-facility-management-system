<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Facility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestVenueRatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_request_venue_choices_show_the_published_rate_and_unit(): void
    {
        Facility::create([
            'name' => 'PaghiUsA Hall',
            'location' => 'Main Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        $this->get(route('public.request.create'))
            ->assertOk()
            ->assertSee('PaghiUsA Hall')
            ->assertSee('₱ 15,000.00 / day')
            ->assertSee('Up to 600 persons')
            ->assertSee('title="Seating: 500-600 persons"', false)
            ->assertSeeInOrder(['Air-conditioned', 'Sound system', '700 chairs', '10 long tables', '4 industrial fans'])
            ->assertSee('title="700 monoblock chairs"', false);

        $this->get(route('public.rates'))
            ->assertOk()
            ->assertSee('Estimated seating capacity: 500-600 persons');
    }

    public function test_public_venue_pages_hide_classrooms_and_open_space(): void
    {
        foreach ([route('public.rates'), route('public.guest')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('Class Room/s')
                ->assertDontSee('Open Space');
        }

        $this->assertNotNull(\App\Support\VenueRates::find('Open Space'));
        $this->assertNotNull(\App\Support\VenueRates::find('Class Room/s'));
    }

    public function test_public_request_includes_active_college_linked_venues_but_not_deactivated_venues(): void
    {
        $college = College::create(['name' => 'College of Arts and Sciences']);
        Facility::create([
            'name' => 'College Arts AVR',
            'owner_type' => 'college',
            'owner_college' => $college->name,
            'college_id' => $college->id,
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        Facility::create([
            'name' => 'Deactivated Practice Hall',
            'owner_type' => 'gsu',
            'is_active' => false,
            'availability_status' => 'available',
        ]);

        $this->get(route('public.request.create'))
            ->assertOk()
            ->assertSee('College Arts AVR')
            ->assertDontSee('Deactivated Practice Hall');
    }
}
