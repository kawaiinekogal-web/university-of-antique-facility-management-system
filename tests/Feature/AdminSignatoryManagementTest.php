<?php

namespace Tests\Feature;

use App\Models\Signatory;
use App\Models\College;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminSignatoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_signatory_forms_offer_only_active_units_matching_the_signatory_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CCIS', 'is_active' => true]);
        College::create(['name' => 'Disabled College', 'is_active' => false]);
        $organization = Organization::create(['name' => 'Student Council', 'is_active' => true]);
        $disabledOrganization = Organization::create(['name' => 'Disabled Organization', 'is_active' => false]);

        $this->actingAs($admin)
            ->get(route('admin.signatories.create'))
            ->assertOk()
            ->assertSee('value="college:' . $college->id . '"', false)
            ->assertSee('value="organization:' . $organization->id . '"', false)
            ->assertDontSee('Disabled College')
            ->assertDontSee('Disabled Organization');

        $this->post(route('admin.signatories.store'), [
            'type' => 'dean',
            'name' => 'CCIS Dean',
            'unit_record' => 'organization:' . $organization->id,
            'is_active' => '1',
        ])->assertSessionHasErrors('unit_record');

        $this->post(route('admin.signatories.store'), [
            'type' => 'org_adviser',
            'name' => 'Inactive Adviser',
            'unit_record' => 'organization:' . $disabledOrganization->id,
            'is_active' => '1',
        ])->assertSessionHasErrors('unit_record');

        $this->post(route('admin.signatories.store'), [
            'type' => 'dean',
            'name' => 'CCIS Dean',
            'unit_record' => 'college:' . $college->id,
            'is_active' => '1',
        ])->assertRedirect(route('admin.signatories.index'));

        $this->assertDatabaseHas('signatories', [
            'type' => 'dean',
            'name' => 'CCIS Dean',
            'unit' => 'CCIS',
            'college_id' => $college->id,
            'organization_id' => null,
        ]);

        $this->post(route('admin.signatories.store'), [
            'type' => 'org_adviser',
            'name' => 'Council Adviser',
            'unit_record' => 'organization:' . $organization->id,
            'is_active' => '1',
        ])->assertRedirect(route('admin.signatories.index'));

        $this->assertDatabaseHas('signatories', [
            'type' => 'org_adviser',
            'name' => 'Council Adviser',
            'unit' => 'Student Council',
            'college_id' => null,
            'organization_id' => $organization->id,
        ]);

        $this->post(route('admin.signatories.store'), [
            'type' => 'gsu_head',
            'name' => 'GSU Head',
            'is_active' => '1',
        ])->assertRedirect(route('admin.signatories.index'));

        $this->assertDatabaseHas('signatories', [
            'type' => 'gsu_head',
            'name' => 'GSU Head',
            'unit' => 'GSU',
            'college_id' => null,
            'organization_id' => null,
        ]);
    }

    public function test_only_admins_can_manage_signatories(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $collegeStaff = User::factory()->create(['role' => 'college_staff']);
        $signatory = Signatory::create([
            'type' => 'dean',
            'name' => 'College Dean',
            'unit' => 'CCIS',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.signatories.index'))
            ->assertOk();

        $this->actingAs($collegeStaff)
            ->post(route('admin.signatories.store'), [
                'type' => 'program_head',
                'name' => 'Program Head',
                'unit' => 'CCIS',
                'is_active' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($collegeStaff)
            ->put(route('admin.signatories.update', $signatory), [
                'type' => 'dean',
                'name' => 'Changed Dean',
                'unit' => 'CCIS',
                'is_active' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($collegeStaff)
            ->delete(route('admin.signatories.destroy', $signatory))
            ->assertForbidden();
    }
}
