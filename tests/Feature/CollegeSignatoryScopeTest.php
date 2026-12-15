<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\Notification;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A college request may only be "Noted by" an active signatory of the requester's own college. */
class CollegeSignatoryScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_own_college_dean_is_saved_but_another_colleges_dean_is_refused(): void
    {
        $mine = College::create(['name' => 'Test College A ' . uniqid()]);
        $other = College::create(['name' => 'Test College B ' . uniqid()]);
        $myDean = Signatory::create(['type' => 'dean', 'name' => 'Dr. Own Dean', 'unit' => $mine->name, 'college_id' => $mine->id, 'is_active' => true]);
        $inactiveDean = Signatory::create(['type' => 'dean', 'name' => 'Inactive Managed Dean', 'unit' => $mine->name, 'college_id' => $mine->id, 'is_active' => false]);
        $otherDean = Signatory::create(['type' => 'dean', 'name' => 'Dr. Other Dean', 'unit' => $other->name, 'college_id' => $other->id, 'is_active' => true]);
        $user = User::create([
            'name' => 'Scope Test User', 'last_name' => 'User', 'email' => 'scope-' . uniqid() . '@example.test',
            'password' => Hash::make('Secret#Pass1'), 'role' => 'college_staff', 'college_id' => $mine->id, 'college_name' => $mine->name, 'is_active' => true,
        ]);
        $facilityStaff = User::create([
            'name' => 'Facility Staff', 'email' => 'facility-' . uniqid() . '@example.test',
            'password' => Hash::make('Secret#Pass1'), 'role' => 'facility_staff', 'is_active' => true,
        ]);
        $regularStaff = User::create([
            'name' => 'Regular Staff', 'email' => 'regular-' . uniqid() . '@example.test',
            'password' => Hash::make('Secret#Pass1'), 'role' => 'college_staff', 'position' => 'Dean',
            'college_id' => $mine->id, 'college_name' => $mine->name, 'is_active' => true,
        ]);
        User::create([
            'name' => 'Inactive Staff', 'email' => 'inactive-' . uniqid() . '@example.test',
            'password' => Hash::make('Secret#Pass1'), 'role' => 'college_staff', 'position' => 'Program Head',
            'college_id' => $mine->id, 'college_name' => $mine->name, 'is_active' => false,
        ]);

        $this->actingAs($user)
            ->get(route('college.requests.facilities.create'))
            ->assertOk()
            ->assertSee('name="noted_signatory_id"', false)
            ->assertSee('Dr. Own Dean')
            ->assertDontSee('Inactive Managed Dean')
            ->assertDontSee('Regular Staff')
            ->assertDontSee('Inactive Staff')
            ->assertDontSee('type="radio" name="noted_signatory_id"', false);

        $this->actingAs($user)->post('/college/requests/facilities', $this->request("user:{$regularStaff->id}"))
            ->assertSessionHasErrors('noted_signatory_id');
        $this->actingAs($user)->post('/college/requests/facilities', $this->request("dean:{$inactiveDean->id}"))
            ->assertSessionHasErrors('noted_signatory_id');

        // Another college's dean (e.g. an edited form value): refused, nothing saved
        $this->actingAs($user)->post('/college/requests/facilities', $this->request("dean:{$otherDean->id}"))
            ->assertSessionHasErrors('noted_signatory_id');
        // Right person, wrong type prefix: refused too
        $this->actingAs($user)->post('/college/requests/facilities', $this->request("program_head:{$myDean->id}"))
            ->assertSessionHasErrors('noted_signatory_id');
        $this->actingAs($user)->post('/college/requests/facilities', $this->request(''))
            ->assertSessionHasErrors('noted_signatory_id');
        $this->actingAs($user)->post('/college/requests/facilities', $this->request('custom'))
            ->assertSessionHasErrors(['noted_signatory_custom', 'noted_signatory_position']);
        $this->assertFalse(FormSubmission::where('requester_id', $user->id)->exists());

        // Own college's dean: saved with that name
        $this->actingAs($user)->post('/college/requests/facilities', $this->request("dean:{$myDean->id}"))->assertSessionHasNoErrors();
        $payload = FormSubmission::where('requester_id', $user->id)->latest('id')->firstOrFail()->payload;
        $this->assertSame('Dr. Own Dean', $payload['noted_signatory_name']);
        $this->assertSame('Dean', $payload['noted_signatory_position']);

        // Someone else: name and typed position are both saved
        $this->actingAs($user)->post('/college/requests/facilities', $this->request('custom') + ['noted_signatory_custom' => 'Ms. Typed Head', 'noted_signatory_position' => 'OIC Dean'])
            ->assertSessionHasNoErrors();
        $payload = FormSubmission::where('requester_id', $user->id)->latest('id')->firstOrFail()->payload;
        $this->assertSame(['Ms. Typed Head', 'OIC Dean'], [$payload['noted_signatory_name'], $payload['noted_signatory_position']]);
        $notification = Notification::where('user_id', $facilityStaff->id)->where('type', 'form_pending_admin')->latest('id')->firstOrFail();
        $this->assertSame($user->name . ' from ' . $mine->name . ' submitted a new utilization request.', $notification->message);

        $this->actingAs($user)->post('/college/requests/facilities', $this->request('') + ['noted_signatory_na' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            $user->name,
            FormSubmission::where('requester_id', $user->id)->latest('id')->firstOrFail()->payload['noted_signatory_name']
        );
    }

    private function request(string $notedBy): array
    {
        $facility = Facility::create(['name' => 'Scope Hall ' . uniqid(), 'location' => 'Campus', 'owner_type' => 'gsu', 'is_active' => true, 'availability_status' => 'available']);

        return [
            'date_activity' => now()->addDays(40)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00',
            'facility_ids' => [$facility->id], 'purpose' => str_pad('Signatory scope test', 100, ' details'), 'number_of_persons' => 20,
            'noted_signatory_id' => $notedBy,
        ];
    }
}
