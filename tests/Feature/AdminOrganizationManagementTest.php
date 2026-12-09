<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\AuditLog;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminOrganizationManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_org_staff_account_uses_a_managed_organization(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $organization = Organization::create([
            'name' => 'Managed Student Council',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('name="organization_id"', false)
            ->assertSee('Managed Student Council');

        $this->post(route('admin.users.store'), [
            'name' => 'Jamie',
            'last_name' => 'Reyes',
            'email' => 'managed-org-' . uniqid() . '@example.test',
            'role' => 'org_staff',
            'organization_id' => $organization->id,
            'position' => 'President',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'role' => 'org_staff',
            'organization_name' => 'Managed Student Council',
        ]);
    }

    public function test_legacy_org_assignment_is_preserved_when_editing_an_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create([
            'role' => 'org_staff',
            'organization_name' => 'Unmanaged Legacy Organization',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $staff))
            ->assertOk()
            ->assertSee('Unmanaged Legacy Organization (keep existing assignment)');

        $this->put(route('admin.users.update', $staff), [
            'name' => $staff->name,
            'last_name' => $staff->last_name,
            'email' => $staff->email,
            'role' => 'org_staff',
            'organization_id' => 'legacy',
            'position' => 'Secretary',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame('Unmanaged Legacy Organization', $staff->fresh()->organization_name);
        $this->assertSame('Secretary', $staff->fresh()->position);
    }

    public function test_admin_can_create_rename_and_disable_an_organization_without_losing_linked_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create([
            'role' => 'org_staff',
            'organization_name' => 'Student Council',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.organizations.store'), [
                'name' => 'Student Council',
                'short_name' => 'SC',
                'description' => 'Student organization',
            ])
            ->assertRedirect(route('admin.organizations.index'));

        $organization = Organization::where('name', 'Student Council')->firstOrFail();
        $signatory = Signatory::create([
            'type' => 'org_adviser',
            'name' => 'Council Adviser',
            'unit' => $organization->name,
            'organization_id' => $organization->id,
            'is_active' => true,
        ]);

        $this->put(route('admin.organizations.update', $organization), [
            'name' => 'Antique Student Council',
            'short_name' => 'ASC',
            'description' => 'Updated organization',
        ])->assertRedirect(route('admin.organizations.index'));

        $this->assertSame('Antique Student Council', $staff->fresh()->organization_name);
        $this->assertSame('Antique Student Council', $signatory->fresh()->unit);
        $signatoryLog = AuditLog::where('subject_type', Signatory::class)
            ->where('subject_id', $signatory->id)
            ->where('action', 'updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame($admin->id, $signatoryLog->actor_id);
        $this->assertSame('Student Council', $signatoryLog->old_values['unit']);
        $this->assertSame('Antique Student Council', $signatoryLog->new_values['unit']);

        $this->patch(route('admin.organizations.disable', $organization))
            ->assertRedirect(route('admin.organizations.index'));

        $this->assertFalse($organization->fresh()->is_active);
        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'name' => 'Antique Student Council',
        ]);
        $this->assertSame('Antique Student Council', $staff->fresh()->organization_name);
    }
}
