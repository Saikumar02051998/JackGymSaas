<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function index(Request $request)
    {
        $gymId = current_gym()?->id;

        $query = SupportTicket::with(['user', 'gym', 'messages' => fn ($q) => $q->latest()->take(1)])
            ->when(! $this->isSuperAdmin(), fn ($q) => $q->where('gym_id', $gymId));

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('priority') && $request->input('priority') !== 'all') {
            $query->where('priority', $request->input('priority'));
        }

        $tickets = $query->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'resolved' THEN 3 WHEN 'closed' THEN 4 ELSE 5 END")
            ->orderByDesc('updated_at')
            ->paginate(15)->withQueryString();

        $scope = fn () => SupportTicket::query()->when(! $this->isSuperAdmin(), fn ($q) => $q->where('gym_id', $gymId));

        $counts = [
            'open' => $scope()->where('status', 'open')->count(),
            'in_progress' => $scope()->where('status', 'in_progress')->count(),
            'resolved' => $scope()->where('status', 'resolved')->count(),
        ];

        return view('support.index', compact('tickets', 'counts'));
    }

    public function show(SupportTicket $ticket)
    {
        $this->authorizeTicket($ticket);

        $ticket->load(['user', 'gym', 'messages.user']);

        return view('support.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        abort_unless(auth()->user()->hasPermission('support.reply'), 403);
        $this->authorizeTicket($ticket);

        $data = $request->validate([
            'message' => ['required', 'string'],
        ]);

        SupportTicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => auth()->id(),
            'message' => $data['message'],
        ]);

        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        }

        audit_log('support.replied', 'support', $ticket->id, "Replied to support ticket #{$ticket->id}");

        $this->notifications->supportReply($ticket->fresh('user'), auth()->id());

        return back()->with('success', 'Reply sent.');
    }

    public function updateStatus(Request $request, SupportTicket $ticket)
    {
        abort_unless(auth()->user()->hasPermission('support.reply'), 403);
        $this->authorizeTicket($ticket);

        $data = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
        ]);

        $ticket->update(['status' => $data['status']]);

        audit_log('support.status_changed', 'support', $ticket->id, "Ticket #{$ticket->id} status set to {$data['status']}");

        return back()->with('success', 'Ticket status updated.');
    }

    /**
     * The platform super admin handles tickets from every gym.
     * Gym staff only handle their own gym's tickets.
     */
    private function isSuperAdmin(): bool
    {
        return auth()->user()?->hasRole('saas_owner') ?? false;
    }

    private function authorizeTicket(SupportTicket $ticket): void
    {
        if ($this->isSuperAdmin()) {
            return;
        }

        abort_unless((int) $ticket->gym_id === (int) current_gym()?->id, 404, 'Ticket not found.');
    }
}
