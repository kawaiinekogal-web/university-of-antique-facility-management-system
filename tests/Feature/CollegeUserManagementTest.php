<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CollegeUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_gsu_admin_assigns_the_single_college_admin_and_college_admin_cannot_promote_staff(): void
    {
        Notification::fake();
        $gsuAdmin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CCIS', 'is_active' => true]);
        $account = [
            'name' => 'Jamie College',
            'last_name' => 'College',
            'email' => 'college-admin@example.test',
            'role' => 'college_staff',
            'college_id' => $college->id,
            'position' => 'College Admin',
        ];

        $this->actingAs($gsuAdmin)->post(route('admin.users.store'), $account)
            ->assertRedirect(route('admin.users.index'));

        $collegeAdmin = User::where('email', $account['email'])->firstOrFail();
        $this->assertSame($college->id, $collegeAdmin->college_id);
        $this->assertSame('College Admin', $collegeAdmin->position);

        $duplicate = $account;
        $duplicate['email'] = 'another-college-admin@example.test';
        $this->actingAs($gsuAdmin)->post(route('admin.users.store'), $duplicate)
            ->assertSessionHasErrors('position');
        $this->assertDatabaseMissing('users', ['email' => $duplicate['email']]);

        $staff = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'Secretary',
        ]);
        $this->actingAs($collegeAdmin)->post(route('college.users.store'), [
            'name' => 'Taylor Staff',
            'last_name' => 'Staff',
            'email' => 'staff-admin-attempt@example.test',
            'position' => 'College Admin',
        ])->assertSessionHasErrors('position');
        $this->assertDatabaseMissing('users', ['email' => 'staff-admin-attempt@example.test']);
        $this->assertSame('Secretary', $staff->fresh()->position);
    }

    public function test_gsu_admin_can_reassign_the_college_admin_designation_but_not_duplicate_it(): void
    {
        $gsuAdmin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CCIS', 'is_active' => true]);
        $first = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'Secretary',
        ]);
        $second = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'Dean',
        ]);

        $this->actingAs($gsuAdmin)->put(route('admin.users.update', $first), $this->adminUpdate($first, $college, 'College Admin'))
            ->assertRedirect(route('admin.users.index'));
        $this->actingAs($gsuAdmin)->put(route('admin.users.update', $second), $this->adminUpdate($second, $college, 'College Admin'))
            ->assertSessionHasErrors('position');

        $this->actingAs($gsuAdmin)->put(route('admin.users.update', $first), $this->adminUpdate($first, $college, 'Secretary'))
            ->assertRedirect(route('admin.users.index'));
        $this->actingAs($gsuAdmin)->put(route('admin.users.update', $second), $this->adminUpdate($second, $college, 'College Admin'))
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame('Secretary', $first->fresh()->position);
        $this->assertSame('College Admin', $second->fresh()->position);
    }

    public function test_only_the_gsu_designated_college_admin_can_manage_staff_in_their_own_college(): void
    {
        $college = College::create(['name' => 'CCIS', 'is_active' => true]);
        $otherCollege = College::create(['name' => 'CEA', 'is_active' => true]);
        $unassigned = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'Dean',
        ]);
        $collegeAdmin = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'College Admin',
        ]);
        $outsider = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $otherCollege->id,
            'college_name' => $otherCollege->name,
        ]);

        $this->actingAs($unassigned)->get(route('college.users.index'))
            ->assertOk()
            ->assertSee('No active College Admin is assigned to this college.')
            ->assertDontSee('Add user');
        $this->actingAs($unassigned)->get(route('college.users.create'))->assertForbidden();

        $this->actingAs($collegeAdmin)->get(route('college.users.index'))
            ->assertOk()
            ->assertDontSee('No active College Admin is assigned to this college.')
            ->assertSee('Add user');
        $this->actingAs($collegeAdmin)->get(route('college.users.create'))
            ->assertOk()
            ->assertDontSee('name="password"', false)
            ->assertDontSee('name="password_confirmation"', false);

        $staff = User::factory()->create([
            'role' => 'college_staff',
            'college_id' => $college->id,
            'college_name' => $college->name,
            'position' => 'Secretary',
        ]);
        $this->actingAs($collegeAdmin)->get(route('college.users.edit', $staff))
            ->assertOk()
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false);
        $this->actingAs($collegeAdmin)->patch(route('college.users.deactivate', $staff))
            ->assertSessionHas('status');
        $this->assertFalse($staff->fresh()->is_active);
        $this->actingAs($collegeAdmin)->patch(route('college.users.deactivate', $outsider))->assertNotFound();

        $this->actingAs($collegeAdmin)->put(route('college.users.update', $collegeAdmin), [
            'name' => $collegeAdmin->name,
            'last_name' => $collegeAdmin->last_name,
            'email' => $collegeAdmin->email,
            'position' => 'Dean',
        ])->assertSessionHasErrors('position');
        $this->assertSame('College Admin', $collegeAdmin->fresh()->position);
    }

    private function adminUpdate(User $user, College $college, string $position): array
    {
        return [
            'name' => $user->name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'role' => 'college_staff',
            'college_id' => $college->id,
            'position' => $position,
        ];
    }
}
