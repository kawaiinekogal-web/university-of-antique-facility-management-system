<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HandlesTicketMessages;
use App\Models\MaintenanceTicket;
use App\Models\MaintenanceTicketMessage;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MaintenanceTicketController extends Controller
{
    use HandlesTicketMessages;

    private const ACTIVE_STATUSES = ['notified', 'pending', 'ongoing'];

    private const COMPLETED_STATUSES = ['success', 'replacement', 'failed', 'completed', 'rejected'];

    public function __construct(protected NotificationService $notifications)
    {
    }

    public function index()
    {
        $activeTickets = MaintenanceTicket::with(['requester', 'facility'])
            ->whereNotIn('status', self::COMPLETED_STATUSES)
            ->latest()
            ->paginate(15, ['*'], 'active_page');

        $completedTickets = MaintenanceTicket::with(['requester', 'facility'])
            ->whereIn('status', self::COMPLETED_STATUSES)
            ->latest('completed_at')
            ->paginate(15, ['*'], 'completed_page');

        return view('admin.maintenance-tickets.index', [
            'activeTickets' => $activeTickets,
            'completedTickets' => $completedTickets,
            'showCompleted' => false,
        ]);
    }

    public function completed()
    {
        $activeTickets = MaintenanceTicket::with(['requester', 'facility'])
            ->whereNotIn('status', self::COMPLETED_STATUSES)
            ->latest()
            ->paginate(15, ['*'], 'active_page');

        $completedTickets = MaintenanceTicket::with(['requester', 'facility'])
            ->whereIn('status', self::COMPLETED_STATUSES)
            ->latest('completed_at')
            ->paginate(15, ['*'], 'completed_page');

        return view('admin.maintenance-tickets.index', [
            'activeTickets' => $activeTickets,
            'completedTickets' => $completedTickets,
            'showCompleted' => true,
        ]);
    }

    public function records(Request $request)
    {
        $year = filter_var($request->query('year', now()->year), FILTER_VALIDATE_INT);
        $year = $year !== false && $year >= 2024 && $year <= 2100 ? $year : now()->year;

        $month = filter_var($request->query('month', now()->month), FILTER_VALIDATE_INT);
        $month = $month !== false && $month >= 1 && $month <= 12 ? $month : now()->month;

        $counts = MaintenanceTicket::query()
            ->whereYear('created_at', $year)
            ->selectRaw(
                'MONTH(created_at) as report_month, COUNT(*) as total,
                SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as open_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as ongoing_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as replacement_count',
                ['notified', 'pending', 'ongoing', 'success', 'replacement', 'failed']
            )
            ->groupByRaw('MONTH(created_at)')
            ->get()
            ->keyBy('report_month');

        $months = collect(range(1, 12))->mapWithKeys(function ($monthNumber) use ($counts) {
            $row = $counts->get($monthNumber);

            return [$monthNumber => [
                'total' => (int) ($row->total ?? 0),
                'open' => (int) ($row->open_count ?? 0),
                'ongoing' => (int) ($row->ongoing_count ?? 0),
                'success' => (int) ($row->success_count ?? 0),
                'replacement' => (int) ($row->replacement_count ?? 0),
            ]];
        });

        $completedByMonth = DashboardController::countByMonth(
            MaintenanceTicket::where('status', 'success'),
            'completed_at',
            $year
        );
        $completedTickets = MaintenanceTicket::where('status', 'success')
            ->whereNotNull('completed_at')
            ->whereYear('created_at', $year)
            ->get(['created_at', 'completed_at']);
        $avgDays = $completedTickets->isEmpty()
            ? null
            : round($completedTickets->avg(fn (MaintenanceTicket $ticket) => $ticket->created_at->diffInDays($ticket->completed_at)), 1);
        $tickets = MaintenanceTicket::with(['requester', 'facility'])
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->latest()
            ->get();

        return view('admin.repair-records.index', compact(
            'year',
            'month',
            'months',
            'completedByMonth',
            'avgDays',
            'tickets'
        ));
    }

    public function show(MaintenanceTicket $ticket)
    {
        $ticket->load(['requester', 'facility', 'messages.user']);

        return view('admin.maintenance-tickets.show', compact('ticket'));
    }

    /** The conversation is with college staff only (org tickets have no thread). */
    protected function authorizeConversation(MaintenanceTicket $ticket): void
    {
        abort_unless($ticket->requester?->isCollegeStaff(), 404);
    }

    protected function notifyNewMessage(MaintenanceTicket $ticket, MaintenanceTicketMessage $message): void
    {
        // Repair tickets are shared within the college, so the whole college hears the reply
        foreach ($ticket->requester->collegeTeamIds() as $memberId) {
            $this->notifications->notifyUser(
                $memberId,
                'maintenance_ticket_message',
                'New reply on a repair request',
                auth()->user()->name . " replied on {$ticket->ticket_code} ({$ticket->subject}): " . $this->messagePreview($message),
                ['ticket_id' => $ticket->id, 'ticket_code' => $ticket->ticket_code, 'message_id' => $message->id]
            );
        }
    }

    protected function ticketRoute(): string
    {
        return 'admin.maintenance-tickets.show';
    }

    public function update(Request $request, MaintenanceTicket $ticket)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'ongoing', 'success', 'replacement'])],
            'admin_remarks' => ['required_if:status,replacement', 'nullable', 'string', 'max:5000'],
            'failure_reason' => ['required_if:status,replacement', 'nullable', 'string', 'max:5000'],
            'resolution_action' => ['required_if:status,replacement', 'nullable', 'string', 'max:5000'],
            'replacement_recommendation' => ['nullable', 'string', 'max:5000'],
        ]);

        $statusChanged = $ticket->status !== $validated['status'];
        $remarksChanged = trim((string) $ticket->admin_remarks) !== trim((string) ($validated['admin_remarks'] ?? ''));
        $ticket->status = $validated['status'];
        $ticket->admin_remarks = $validated['admin_remarks'] ?? null;
        $ticket->failure_reason = $validated['failure_reason'] ?? null;
        $ticket->resolution_action = $validated['resolution_action'] ?? null;
        $ticket->replacement_recommendation = $validated['replacement_recommendation'] ?? null;
        $ticket->completed_at = in_array($ticket->status, self::COMPLETED_STATUSES, true) ? now() : null;
        $ticket->save();

        // Tell the sender (and, for college tickets, the whole college) about a new status or a new update
        if (($statusChanged || $remarksChanged) && $ticket->requester) {
            $statusLabel = ucfirst($ticket->status);
            $remarks = $ticket->admin_remarks ? " Admin update: {$ticket->admin_remarks}" : '';
            foreach ($ticket->requester->collegeTeamIds() as $memberId) {
                $this->notifications->notifyUser(
                    $memberId,
                    'maintenance_ticket_updated',
                    $statusChanged ? "Repair request {$statusLabel}" : 'Repair request updated',
                    "{$ticket->ticket_code} ({$ticket->subject}) is now {$statusLabel}.{$remarks}",
                    ['ticket_id' => $ticket->id, 'ticket_code' => $ticket->ticket_code, 'status' => $ticket->status]
                );
            }
        }

        return redirect()->route('admin.maintenance-tickets.show', $ticket)
            ->with('status', 'Ticket updated.');
    }
}