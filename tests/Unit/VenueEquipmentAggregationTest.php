<?php

namespace Tests\Unit;

use App\Models\FormSubmission;
use PHPUnit\Framework\TestCase;

class VenueEquipmentAggregationTest extends TestCase
{
    public function test_totals_are_summed_across_venues_and_duplicate_other_items_are_combined(): void
    {
        $totals = FormSubmission::aggregateVenueEquipment([
            [
                'equipment' => ['monobloc_chair' => 20, 'table' => 2],
                'equipment_others' => [['name' => 'Projector', 'qty' => 1]],
            ],
            [
                'equipment' => ['monobloc_chair' => 15, 'sound' => 1],
                'equipment_others' => [['name' => ' projector ', 'qty' => 2]],
            ],
        ]);

        $this->assertSame(35, $totals['equipment']['monobloc_chair']);
        $this->assertSame(2, $totals['equipment']['table']);
        $this->assertSame(1, $totals['equipment']['sound']);
        $this->assertSame(0, $totals['equipment']['led']);
        $this->assertSame([['name' => 'Projector', 'qty' => 3]], $totals['equipment_others']);
    }
}
