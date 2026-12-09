<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\AuditLog;
use App\Models\Facility;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminCollegeManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_rename_a_college_without_orphaning_linked_or_legacy_users(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CCS', 'short_name' => 'CCS', 'is_active' => true]);
        $linkedUser = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => 'CCS',
        ]);
        $legacyUser = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => null,
            'college_name' => ' ccs ',
        ]);
        $facility = Facility::create([
            'name' => 'CCS-owned venue',
            'owner_type' => 'college',
            'owner_college' => 'CCS',
            'college_id' => $college->id,
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $signatory = Signatory::create([
            'type' => 'dean',
            'name' => 'College Dean',
            'unit' => 'CCS',
            'college_id' => $college->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->put(route('admin.colleges.update', $college), [
            'name' => 'CCIS',
            'short_name' => 'CCIS',
        ])->assertRedirect(route('admin.colleges.index'));

        $this->assertSame('CCIS', $linkedUser->fresh()->college_name);
        $this->assertSame($college->id, $legacyUser->fresh()->college_id);
        $this->assertSame('CCIS', $legacyUser->fresh()->college_name);
        $this->assertSame('CCIS', $facility->fresh()->owner_college);
        $this->assertSame($college->id, $facility->fresh()->college_id);
        $this->assertSame('CCIS', $signatory->fresh()->unit);
        $signatoryLog = AuditLog::where('subject_type', Signatory::class)
            ->where('subject_id', $signatory->id)
            ->where('action', 'updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame($admin->id, $signatoryLog->actor_id);
        $this->assertSame('CCS', $signatoryLog->old_values['unit']);
        $this->assertSame('CCIS', $signatoryLog->new_values['unit']);
    }

    public function test_admin_can_migrate_users_and_disable_a_college_without_deleting_it(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $source = College::create(['name' => 'Old College', 'is_active' => true]);
        $target = College::create(['name' => 'New College', 'is_active' => true]);
        $linkedUser = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $source->id,
            'college_name' => $source->name,
        ]);
        $legacyUser = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => null,
            'college_name' => $source->name,
        ]);

        $this->actingAs($admin)->post(route('admin.colleges.migrate-users', $source), [
            'target_college_id' => $target->id,
        ])->assertRedirect(route('admin.colleges.index'));

        foreach ([$linkedUser, $legacyUser] as $user) {
            $this->assertSame($target->id, $user->fresh()->college_id);
            $this->assertSame($target->name, $user->fresh()->college_name);
        }

        $this->patch(route('admin.colleges.disable', $source))
            ->assertRedirect(route('admin.colleges.index'));
        $this->assertFalse($source->fresh()->is_active);
        $this->assertDatabaseHas('colleges', ['id' => $source->id, 'name' => 'Old College']);
    }

    public function test_facility_ownership_uses_an_existing_college_from_a_dropdown(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'College of Science', 'is_active' => true]);
        $inactiveCollege = College::create(['name' => 'Inactive College', 'is_active' => false]);
        $facilityData = [
            'name' => 'Science Hall',
            'location' => 'Main Campus',
            'owner_type' => 'college',
            'college_id' => $college->id,
        ];

        $this->actingAs($admin)->get(route('admin.facilities.create'))
            ->assertOk()
            ->assertSee('<select name="college_id" id="college_id"', false)
            ->assertSee('value="' . $college->id . '"', false)
            ->assertDontSee('value="' . $inactiveCollege->id . '"', false)
            ->assertSee(route('admin.colleges.index'));

        $invalidFacilityData = $facilityData;
        $invalidFacilityData['college_id'] = $inactiveCollege->id;
        $this->actingAs($admin)->from(route('admin.facilities.create'))
            ->post(route('admin.facilities.store'), $invalidFacilityData)
            ->assertSessionHasErrors([
                'college_id' => 'That college is no longer active. Choose an active college.',
            ]);

        $this->actingAs($admin)->post(route('admin.facilities.store'), $facilityData)
            ->assertRedirect(route('admin.facilities.index'));

        $facility = Facility::where('name', 'Science Hall')->firstOrFail();
        $this->assertSame($college->name, $facility->owner_college);
        $this->assertSame($college->id, $facility->college_id);

        $editable = Facility::create([
            'name' => 'Temporary GSU Venue',
            'location' => 'Main Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $this->actingAs($admin)->get(route('admin.facilities.edit', $editable))
            ->assertOk()
            ->assertSee('<select name="college_id" id="college_id"', false)
            ->assertSee('value="' . $college->id . '"', false);
    }
}
