<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminEquipmentCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_manages_requestable_items_without_changing_inventory_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.equipment.store'), [
                'name' => 'Portable Screen',
                'category' => 'presentation',
                'is_requestable' => '1',
            ])
            ->assertRedirect(route('admin.equipment.index'));

        $equipment = Equipment::where('name', 'Portable Screen')->firstOrFail();
        $this->assertTrue($equipment->is_active);
        $this->assertTrue($equipment->is_requestable);
        $this->assertSame(0, $equipment->total_quantity);

        $this->get(route('public.request.create'))
            ->assertOk()
            ->assertSee('Portable Screen');

        $this->put(route('admin.equipment.update', $equipment), [
            'name' => 'Portable Screen',
            'category' => 'presentation',
            'is_requestable' => '0',
            'is_active' => '0',
        ])->assertRedirect(route('admin.equipment.index'));

        $equipment->refresh();
        $this->assertFalse($equipment->is_active);
        $this->assertFalse($equipment->is_requestable);
        $this->assertSame(0, $equipment->total_quantity);
    }
}
