<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\Notification;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OrgFacilityRequestSubmissionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_org_request_selects_a_saved_college_signatory_and_uses_its_name(): void
    {
        $facilityStaff = User::create([
            'name' => 'Facility Staff',
            'email' => 'facility-staff-' . uniqid() . '@example.test',
            'password' => 'test-password',
            'role' => 'facility_staff',
        ]);
        $user = User::create([
            'name' => 'Org Signatory Test',
            'last_name' => 'User',
            'email' => 'org-signatory-' . uniqid() . '@example.test',
            'password' => 'test-password',
            'role' => 'org_staff',
            'organization_name' => 'Test Student Organization',
        ]);
        $college = College::create(['name' => 'Signatory College ' . uniqid(), 'is_active' => true]);
        $signatory = Signatory::create([
            'type' => 'dean',
            'name' => 'Dr. Managed Dean',
            'unit' => $college->name,
            'college_id' => $college->id,
            'is_active' => true,
        ]);
        $inactiveSignatory = Signatory::create([
            'type' => 'dean',
            'name' => 'Inactive Managed Dean',
            'unit' => $college->name,
            'college_id' => $college->id,
            'is_active' => false,
        ]);
        $facility = Facility::create([
            'name' => 'Org Signatory Venue ' . uniqid(),
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        $this->actingAs($user)
            ->get(route('org.requests.facilities.create'))
            ->assertOk()
            ->assertSee('Dr. Managed Dean')
            ->assertDontSee('Inactive Managed Dean')
            ->assertDontSee('type="radio" name="noted_signatory_id"', false);

        $this->post(route('org.requests.facilities.store'), [
            'date_activity' => now()->addDays(40)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Inactive signatory selection test.', 100, ' Test'),
            'number_of_persons' => 1,
            'noted_signatory_id' => 'dean:' . $inactiveSignatory->id,
        ])->assertSessionHasErrors('noted_signatory_id');

        $this->post(route('org.requests.facilities.store'), [
            'date_activity' => now()->addDays(40)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Managed signatory selection test.', 100, ' Test'),
            'number_of_persons' => 1,
            'noted_signatory_id' => 'dean:' . $signatory->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('org.requests.facilities.index'));

        $submission = FormSubmission::where('requester_id', $user->id)->firstOrFail();
        $this->assertSame('Dr. Managed Dean', $submission->payload['noted_signatory_name']);
        $this->assertSame('Dean', $submission->payload['noted_signatory_position']);
        $notification = Notification::where('user_id', $facilityStaff->id)->where('type', 'form_pending_admin')->latest('id')->firstOrFail();
        $this->assertSame($user->name . ' from ' . $user->organization_name . ' submitted a new utilization request.', $notification->message);
    }

    public function test_org_user_can_submit_facility_request_with_noted_by_marked_not_applicable(): void
    {
        $user = User::create([
            'name' => 'Org Request Test',
            'last_name' => 'Test',
            'email' => 'org-request-' . uniqid() . '@example.test',
            'password' => 'test-password',
            'role' => 'org_staff',
            'organization_name' => 'Test Student Organization',
        ]);
        $facility = Facility::create([
            'name' => 'Org Request Test Venue ' . uniqid(),
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        $response = $this->actingAs($user)->post(route('org.requests.facilities.store'), [
            'date_activity' => now()->addDays(40)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'facility_ids' => [$facility->id],
            'purpose' => str_pad('Automated organization submission test.', 100, ' Test'),
            'number_of_persons' => 1,
            'noted_signatory_na' => '1',
        ]);

        $response->assertRedirect(route('org.requests.facilities.index'));
        $this->assertDatabaseHas('form_submissions', [
            'requester_id' => $user->id,
            'requester_type' => 'org',
            'requester_unit' => 'Test Student Organization',
            'type' => 'facilities_utilization',
        ]);

        $submission = FormSubmission::where('requester_id', $user->id)->firstOrFail();
        $this->assertSame('na', $submission->payload['noted_signatory_id']);
        $this->assertSame('Org Request Test', $submission->payload['noted_signatory_name']);
    }
}
