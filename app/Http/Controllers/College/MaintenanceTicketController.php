<?php

namespace App\Http\Controllers\College;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HandlesTicketMessages;
use App\Models\Facility;
use App\Models\MaintenanceTicket;
use App\Models\MaintenanceTicketMessage;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MaintenanceTicketController extends Controller
{
    use HandlesTicketMessages;

    private const COMPLETED_STATUSES = ['success', 'failed', 'completed', 'rejected'];

    public function __construct(protected NotificationService $notifications)
    {
    }

    public function index()
    {
        return $this->ticketList(false);
    }

    public function completed()
    {
        return $this->ticketList(true);
    }

    private function ticketList(bool $completed)
    {
        // Repair tickets are shared within the college: everyone sees the team's tickets
        $query = MaintenanceTicket::with(['facility', 'requester'])
            ->whereIn('requester_id', auth()->user()->collegeTeamIds());

        if ($completed) {
            $query->whereIn('status', self::COMPLETED_STATUSES)
                ->latest('completed_at');
        } else {
            $query->whereNotIn('status', self::COMPLETED_STATUSES)
                ->latest();
        }

        $tickets = $query->paginate(15);

        return view('college.maintenance-tickets.index', [
            'tickets' => $tickets,
            'showCompleted' => $completed,
        ]);
    }

    public function create()
    {
        $facilities = Facility::where('is_active', true)->orderBy('name')->get();

        return view('college.maintenance-tickets.create', compact('facilities'));
    }

    public function store(Request $request)
    {
        // "Others" in the facility list: the requester types the place instead of picking a facility
        $isOther = $request->input('facility_id') === 'other';

        $validated = $request->validate([
            'facility_id' => $isOther
                ? ['required']
                : ['required', Rule::exists('facilities', 'id')->where('is_active', true)],
            'facility_other' => $isOther ? ['required', 'string', 'max:160'] : ['nullable'],
            'subject' => ['required', 'string', 'max:255'],
            'issue_description' => ['required', 'string', 'min:100', 'max:10000'],
        ], [
            'facility_other.required' => 'Type the place that needs repair in Others.',
            'issue_description.min' => 'Describe the repair or maintenance issue in at least 100 characters.',
        ]);
        $validated['facility_id'] = $isOther ? null : $validated['facility_id'];
        $validated['facility_other'] = $isOther ? trim($validated['facility_other']) : null;

        do {
            $ticketCode = 'RM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
        } while (MaintenanceTicket::where('ticket_code', $ticketCode)->exists());

        $ticket = MaintenanceTicket::create([
            ...$validated,
            'ticket_code' => $ticketCode,
            'requester_id' => auth()->id(),
            'request_method' => 'email',
            'status' => 'notified',
            'requested_at' => now(),
        ]);

        $ticketData = ['ticket_id' => $ticket->id, 'ticket_code' => $ticket->ticket_code];
        $this->notifications->notifyUser(
            auth()->id(),
            'maintenance_ticket_submitted',
            'Repair request sent',
            "Your repair and maintenance request ({$ticketCode}) was sent to the administrators.",
            $ticketData
        );
        $this->notifications->notifyRepairTeam(
            'maintenance_ticket_submitted',
            'New repair request',
            "{$ticketCode}: {$ticket->subject} was submitted by " . auth()->user()->name . '.',
            $ticketData
        );

        return redirect()->route('college.maintenance-tickets.show', $ticket)
            ->with('status', "Request sent. Track it with code {$ticketCode}.");
    }

    public function show(MaintenanceTicket $ticket)
    {
        $this->authorizeConversation($ticket);

        $ticket->load(['facility', 'requester', 'messages.user']);

        return view('college.maintenance-tickets.show', compact('ticket'));
    }

    public function confirmResolution(Request $request, MaintenanceTicket $ticket)
    {
        $this->authorizeConversation($ticket);
        abort_unless($ticket->requester_id === auth()->id(), 403);

        $request->validate(['confirmed' => ['accepted']]);
        if ($ticket->status !== 'awaiting_confirmation') {
            return back()->with('error', 'This repair is not waiting for your confirmation.');
        }

        $ticket->status = 'success';
        $ticket->completed_at = now();
        $ticket->save();

        $this->notifications->notifyRepairTeam(
            'maintenance_ticket_confirmed',
            'Repair resolution confirmed',
            auth()->user()->name . " confirmed that {$ticket->ticket_code} ({$ticket->subject}) is resolved.",
            ['ticket_id' => $ticket->id, 'ticket_code' => $ticket->ticket_code]
        );

        return redirect()->route('college.maintenance-tickets.show', $ticket)
            ->with('status', 'Repair marked complete. This ticket conversation is now closed.');
    }

    /** Anyone in the sender's college can open the ticket and talk with the admins about it. */
    protected function authorizeConversation(MaintenanceTicket $ticket): void
    {
        abort_unless(in_array($ticket->requester_id, auth()->user()->collegeTeamIds(), true), 404);
    }

    protected function notifyNewMessage(MaintenanceTicket $ticket, MaintenanceTicketMessage $message): void
    {
        $data = ['ticket_id' => $ticket->id, 'ticket_code' => $ticket->ticket_code, 'message_id' => $message->id];
        $text = auth()->user()->name . " wrote on {$ticket->ticket_code}: " . $this->messagePreview($message);

        $this->notifications->notifyRepairTeam('maintenance_ticket_message', 'New message on a repair request', $text, $data);

        // The rest of the college sees the ticket too, so let them know
        foreach (array_diff(auth()->user()->collegeTeamIds(), [auth()->id()]) as $memberId) {
            $this->notifications->notifyUser($memberId, 'maintenance_ticket_message', 'New message on a college repair request', $text, $data);
        }
    }

    protected function ticketRoute(): string
    {
        return 'college.maintenance-tickets.show';
    }
}