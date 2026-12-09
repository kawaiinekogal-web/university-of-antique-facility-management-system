<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_review_account_changes_and_secrets_are_redacted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'name' => 'Taylor Example',
            'last_name' => 'Example',
            'role' => 'org_staff',
            'organization_name' => 'Student Council',
        ]);
        $password = str_repeat('a', 92) . 'A!';

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Morgan Example',
            'last_name' => 'Example',
            'contact_number' => '',
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
            'role' => 'org_staff',
            'organization_name' => 'Student Council',
        ])->assertRedirect(route('admin.users.index'));

        $log = AuditLog::query()
            ->where('action', 'updated')
            ->where('subject_type', User::class)
            ->where('subject_id', $user->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('Taylor Example', $log->old_values['name']);
        $this->assertSame('Morgan Example', $log->new_values['name']);
        $this->assertSame('[REDACTED]', $log->new_values['password']);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Audit trail')
            ->assertSee('Morgan Example')
            ->assertSee('[REDACTED]');
    }

    public function test_non_admin_cannot_access_the_audit_trail(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'college_staff']))
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();
    }

    public function test_request_and_booking_actions_record_actor_and_time(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $requester = User::factory()->create(['role' => 'college_staff']);
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $requester->id,
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'pending',
            'payload' => ['date_activity' => '2027-01-01'],
        ]);

        $this->actingAs($admin);
        $submission->status = 'approved';
        $submission->save();

        $approval = AuditLog::where('subject_type', FormSubmission::class)
            ->where('subject_id', $submission->id)
            ->where('action', 'request_approved')
            ->firstOrFail();
        $this->assertSame($admin->id, $approval->actor_id);
        $this->assertSame('pending', $approval->old_values['status']);
        $this->assertSame('approved', $approval->new_values['status']);
        $this->assertNotNull($approval->created_at);

        $booking = Booking::create([
            'requester_id' => $requester->id,
            'start_time' => '2027-01-01 09:00:00',
            'end_time' => '2027-01-01 10:00:00',
            'requester_type' => 'college',
            'requester_unit' => 'Test College',
            'status' => 'reserved',
            'purpose' => 'Audit cancellation test',
            'booking_code' => 'AUDIT-CANCEL-' . uniqid(),
        ]);
        $booking->status = 'cancelled';
        $booking->save();

        $cancellation = AuditLog::where('subject_type', Booking::class)
            ->where('subject_id', $booking->id)
            ->where('action', 'booking_cancelled')
            ->firstOrFail();
        $this->assertSame($admin->id, $cancellation->actor_id);
        $this->assertSame('reserved', $cancellation->old_values['status']);
        $this->assertSame('cancelled', $cancellation->new_values['status']);
        $this->assertNotNull($cancellation->created_at);
    }

    public function test_organization_and_site_settings_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $organization = Organization::create(['name' => 'Audit Test Organization', 'is_active' => true]);
        $created = AuditLog::where('subject_type', Organization::class)
            ->where('subject_id', $organization->id)
            ->where('action', 'created')
            ->firstOrFail();
        $this->assertSame($admin->id, $created->actor_id);

        $setting = SiteSetting::create(['key' => 'welcome_title', 'value' => 'Before']);
        $setting->value = 'After';
        $setting->save();
        $updated = AuditLog::where('subject_type', SiteSetting::class)
            ->where('subject_id', $setting->id)
            ->where('action', 'updated')
            ->firstOrFail();
        $this->assertSame($admin->id, $updated->actor_id);
        $this->assertSame('Before', $updated->old_values['value']);
        $this->assertSame('After', $updated->new_values['value']);
    }

    public function test_submission_audit_keeps_schedule_details_but_redacts_guest_identity(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $submission = FormSubmission::create([
            'type' => 'facilities_utilization',
            'requester_id' => $user->id,
            'requester_type' => 'guest',
            'requester_unit' => 'Test organization',
            'status' => 'pending',
            'payload' => [
                'client_name' => 'Private Guest',
                'date_activity' => '2027-01-01',
                'facility_ids' => [1, 2],
                'time_range' => ['start' => '09:00', 'end' => '12:00'],
            ],
        ]);

        $log = AuditLog::query()
            ->where('subject_type', FormSubmission::class)
            ->where('subject_id', $submission->id)
            ->firstOrFail();

        $this->assertSame('[REDACTED]', $log->new_values['payload']['client_name']);
        $this->assertSame([1, 2], $log->new_values['payload']['facility_ids']);
        $this->assertSame('09:00', $log->new_values['payload']['time_range']['start']);
    }

    public function test_legacy_bcrypt_passwords_remain_verifiable(): void
    {
        $this->assertTrue(Hash::check('legacy-password', bcrypt('legacy-password')));
    }
}
