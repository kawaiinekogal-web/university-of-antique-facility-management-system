<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\MaintenanceTicket;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RepairRecordsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_repair_records_page_shows_monthly_counts_and_selected_month_tickets(): void
    {
        Carbon::setTestNow('2026-07-14 12:00:00');
        $admin = User::create([
            'name' => 'Repair Records Admin',
            'email' => 'repair-records-admin@example.test',
            'role' => 'admin',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $requester = User::create([
            'name' => 'Repair Records Requester',
            'email' => 'repair-records-requester@example.test',
            'role' => 'college_staff',
            'college_name' => 'CCIS',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $facility = Facility::create([
            'name' => 'Repair Records Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);

        $pending = $this->ticket($requester, $facility, 'pending', '2026-06-02 10:00:00');
        $success = $this->ticket($requester, $facility, 'success', '2026-06-10 10:00:00');
        $success->completed_at = '2026-06-20 10:00:00';
        $success->save();
        $replacement = $this->ticket($requester, $facility, 'replacement', '2026-06-15 10:00:00');

        Carbon::setTestNow('2026-07-14 12:00:00');
        $response = $this->actingAs($admin)
            ->get('/admin/repair-records?year=2026&month=6')
            ->assertOk();

        $this->assertSame(3, $response->viewData('months')[6]['total']);
        $this->assertSame(1, $response->viewData('months')[6]['open']);
        $this->assertSame(1, $response->viewData('months')[6]['success']);
        $this->assertSame(1, $response->viewData('months')[6]['replacement']);
        $this->assertSame(1, $response->viewData('completedByMonth')[6]);
        $this->assertSame(10.0, $response->viewData('avgDays'));
        $this->assertEqualsCanonicalizing(
            [$pending->id, $success->id, $replacement->id],
            $response->viewData('tickets')->pluck('id')->all()
        );
    }

    public function test_admin_can_complete_a_repair_ticket_as_replacement(): void
    {
        Carbon::setTestNow('2026-07-14 12:00:00');
        $admin = User::create([
            'name' => 'Repair Update Admin',
            'email' => 'repair-update-admin@example.test',
            'role' => 'admin',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $requester = User::create([
            'name' => 'Repair Update Requester',
            'email' => 'repair-update-requester@example.test',
            'role' => 'college_staff',
            'college_name' => 'CCIS',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $facility = Facility::create([
            'name' => 'Repair Update Hall',
            'location' => 'Test Campus',
            'owner_type' => 'gsu',
            'is_active' => true,
            'availability_status' => 'available',
        ]);
        $ticket = $this->ticket($requester, $facility, 'notified', '2026-07-10 10:00:00');
        Carbon::setTestNow('2026-07-14 12:00:00');

        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyUser')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $this->actingAs($admin)
            ->put(route('admin.maintenance-tickets.update', $ticket), [
                'status' => 'replacement',
                'admin_remarks' => 'The unit is beyond repair and needs replacing.',
                'failure_reason' => 'The motor has failed.',
                'resolution_action' => 'The technician inspected and isolated the unit.',
            ])
            ->assertRedirect(route('admin.maintenance-tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame('replacement', $ticket->status);
        $this->assertNotNull($ticket->completed_at);
        $this->assertSame('The motor has failed.', $ticket->failure_reason);
    }

    private function ticket(User $requester, Facility $facility, string $status, string $receivedAt): MaintenanceTicket
    {
        Carbon::setTestNow($receivedAt);

        return MaintenanceTicket::create([
            'facility_id' => $facility->id,
            'requester_id' => $requester->id,
            'request_method' => 'system',
            'status' => $status,
            'issue_description' => 'Repair records test issue',
            'ticket_code' => 'RM-' . str_replace(['-', ' ', ':'], '', $receivedAt) . '-' . $status,
            'subject' => 'Repair records test request',
        ]);
    }
}
