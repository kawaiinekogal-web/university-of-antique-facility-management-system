<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OrgFacilityRequestSubmissionTest extends TestCase
{
    use DatabaseTransactions;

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
