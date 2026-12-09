<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuestAccessPageTest extends TestCase
{
    public function test_guest_access_page_has_home_back_link_and_optimized_hero_image(): void
    {
        $this->get(route('public.guest'))
            ->assertOk()
            ->assertSee('Back to home')
            ->assertSee('img/facilities/paghiusa-hall.webp');
    }
}
