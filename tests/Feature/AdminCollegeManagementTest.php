<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Facility;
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

        $this->actingAs($admin)->put(route('admin.colleges.update', $college), [
            'name' => 'CCIS',
            'short_name' => 'CCIS',
        ])->assertRedirect(route('admin.colleges.index'));

        $this->assertSame('CCIS', $linkedUser->fresh()->college_name);
        $this->assertSame($college->id, $legacyUser->fresh()->college_id);
        $this->assertSame('CCIS', $legacyUser->fresh()->college_name);
        $this->assertSame('CCIS', $facility->fresh()->owner_college);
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
}
