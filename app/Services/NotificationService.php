<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Gym;
use App\Models\Lead;
use App\Models\Membership;
use App\Models\PersonalTrainingSession;
use App\Models\StaffLeave;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\InAppNotification;

class NotificationService
{
    public function toUser(User|int $user, string $title, string $message, string $type = 'info', ?string $url = null): void
    {
        $user = $user instanceof User ? $user : User::find($user);

        if ($user) {
            $user->notify(new InAppNotification($title, $message, $type, $url));
        }
    }

    /**
     * Send one notification to every user who has one of the given roles.
     *
     * @param  array<int, string>  $roles
     */
    public function toRoles(array $roles, ?int $gymId, string $title, string $message, string $type = 'info', ?string $url = null): void
    {
        $users = User::query()
            ->when($gymId, fn ($query) => $query->where('gym_id', $gymId))
            ->whereHas('roles', fn ($query) => $query->whereIn('slug', $roles))
            ->get();

        foreach ($users as $user) {
            $this->toUser($user, $title, $message, $type, $url);
        }
    }

    /**
     * Send one notification to every gym user who is not a client.
     */
    public function toGymStaff(Gym|int $gym, string $title, string $message, string $type = 'info', ?string $url = null): void
    {
        $gymId = $gym instanceof Gym ? $gym->id : $gym;

        $users = User::where('gym_id', $gymId)
            ->whereHas('roles', fn ($query) => $query->where('slug', '!=', 'client'))
            ->get();

        foreach ($users as $user) {
            $this->toUser($user, $title, $message, $type, $url);
        }
    }

    public function toSaasAdmins(string $title, string $message, string $type = 'info', ?string $url = null): void
    {
        $users = User::whereHas('roles', fn ($query) => $query->where('slug', 'saas_owner'))->get();

        foreach ($users as $user) {
            $this->toUser($user, $title, $message, $type, $url);
        }
    }

    public function checkInRecorded(Client $client, Attendance $record): void
    {
        $this->toUser(
            $client->user,
            'Checked in',
            "You checked in at {$record->check_in}. Have a good workout.",
            'success',
            route('client.attendance')
        );
    }

    public function checkOutRecorded(Client $client, Attendance $record): void
    {
        $minutes = (int) ($record->duration_minutes ?? 0);

        $this->toUser(
            $client->user,
            'Checked out',
            "You checked out at {$record->check_out}. Visit time: {$minutes} minutes.",
            'success',
            route('client.attendance')
        );
    }

    public function autoCheckedOut(Gym $gym, int $members, int $staff): void
    {
        if ($members + $staff === 0) {
            return;
        }

        $closing = (string) $gym->setting('closing_time', '22:00');

        $this->toGymStaff(
            $gym,
            'Auto check-out done',
            "{$members} member(s) and {$staff} staff were checked out at {$closing} because they forgot to check out.",
            'warning',
            route('attendance.index')
        );
    }

    public function clientAdded(Client $client): void
    {
        $this->toRoles(
            ['owner', 'manager', 'receptionist'],
            $client->gym_id,
            'New client added',
            "{$client->display_name} joined the gym.",
            'success',
            route('clients.show', $client)
        );
    }

    public function membershipActivated(Client $client, Membership $membership): void
    {
        $this->toUser(
            $client->user,
            'Membership active',
            "Your membership is active until {$membership->end_date}.",
            'success',
            route('client.membership')
        );
    }

    public function membershipExpired(User $user, string $clientName): void
    {
        $this->toUser(
            $user,
            'Membership expired',
            "The membership for {$clientName} has expired. Please renew it.",
            'warning',
            route('client.membership')
        );
    }

    public function leaveRequested(StaffLeave $leave): void
    {
        $name = $leave->staff?->display_name ?? 'A staff member';

        $this->toRoles(
            ['owner', 'manager'],
            $leave->gym_id,
            'Leave request',
            "{$name} requested leave from {$leave->start_date} to {$leave->end_date}.",
            'info',
            route('staff.leaves.index')
        );
    }

    public function leaveReviewed(StaffLeave $leave): void
    {
        $staff = $leave->staff;

        if (! $staff?->user) {
            return;
        }

        $status = $leave->status;

        $this->toUser(
            $staff->user,
            'Leave '.$status,
            "Your leave from {$leave->start_date} to {$leave->end_date} was {$status}.",
            $status === 'approved' ? 'success' : 'warning',
            route('staff.leaves.index')
        );
    }

    public function supportTicketOpened(SupportTicket $ticket): void
    {
        $title = 'New support ticket #'.$ticket->id;
        $message = "{$ticket->subject} ({$ticket->priority} priority).";

        if ($ticket->gym_id) {
            $this->toRoles(['owner', 'manager'], $ticket->gym_id, $title, $message, 'info', route('support.show', $ticket));
        }

        $this->toSaasAdmins($title, $message, 'info', route('support.show', $ticket));
    }

    public function supportReply(SupportTicket $ticket, ?int $exceptUserId = null): void
    {
        $title = 'New reply on ticket #'.$ticket->id;
        $message = $ticket->subject;

        if ($ticket->user && $ticket->user_id !== $exceptUserId) {
            $this->toUser($ticket->user, $title, $message, 'info', route('client.support.show', $ticket));
        }

        if ($ticket->user_id !== $exceptUserId) {
            if ($ticket->gym_id) {
                $this->toRoles(['owner', 'manager'], $ticket->gym_id, $title, $message, 'info', route('support.show', $ticket));
            }

            $this->toSaasAdmins($title, $message, 'info', route('support.show', $ticket));
        }
    }

    public function appointmentScheduled(Appointment $appointment): void
    {
        $client = $appointment->client;
        $date = $appointment->appointment_date;

        if ($client?->user) {
            $this->toUser(
                $client->user,
                'Appointment booked',
                "Your appointment is on {$date} at {$appointment->appointment_time}.",
                'info',
                route('client.appointments')
            );
        }

        if ($appointment->staff?->user) {
            $this->toUser(
                $appointment->staff->user,
                'New appointment',
                "Appointment with {$client?->display_name} on {$date} at {$appointment->appointment_time}.",
                'info',
                route('appointments.index')
            );
        }
    }

    public function ptScheduled(PersonalTrainingSession $session): void
    {
        $date = $session->session_date;

        if ($session->client?->user) {
            $this->toUser(
                $session->client->user,
                'PT session booked',
                "Your training session is on {$date} at {$session->session_time}.",
                'info',
                route('client.appointments')
            );
        }

        if ($session->trainer?->user) {
            $this->toUser(
                $session->trainer->user,
                'New PT session',
                "Session with {$session->client?->display_name} on {$date} at {$session->session_time}.",
                'info',
                route('pt.index')
            );
        }
    }

    public function leadAssigned(Lead $lead): void
    {
        if (! $lead->assignedTo) {
            return;
        }

        $this->toUser(
            $lead->assignedTo,
            'Lead assigned',
            "{$lead->name} was assigned to you. Follow up on {$lead->follow_up_date}.",
            'info',
            route('leads.show', $lead)
        );
    }

    public function paymentReceivedByStaff(Gym|int $gym, string $clientName, string $amount, string $paymentNo, int $paymentId): void
    {
        $gymId = $gym instanceof Gym ? $gym->id : $gym;

        $this->toRoles(
            ['owner', 'manager', 'accountant', 'receptionist'],
            $gymId,
            'Payment received',
            "Payment {$paymentNo} of {$amount} received from {$clientName}.",
            'success',
            route('payments.show', $paymentId)
        );
    }

    public function subscriptionPaid(Gym $gym, string $planName, string $amount): void
    {
        $this->toRoles(
            ['owner'],
            $gym->id,
            'Subscription payment received',
            "Your {$planName} subscription payment of {$amount} was received. The subscription is active.",
            'success',
            is_saas() ? route('subscription.index') : null
        );
    }

    public function gymRegistered(Gym $gym): void
    {
        $this->toSaasAdmins(
            'New gym registered',
            "{$gym->name} created an account and is waiting for email verification.",
            'success',
            is_saas() ? route('saas.gyms.show', $gym) : null
        );
    }

    public function subscriptionExtended(Gym $gym, string $until): void
    {
        $this->toRoles(
            ['owner'],
            $gym->id,
            'Subscription extended',
            "Your gym subscription is now valid until {$until}.",
            'success',
            is_saas() ? route('subscription.index') : null
        );
    }

    public function gymStatusChanged(Gym $gym, string $status): void
    {
        $this->toRoles(
            ['owner'],
            $gym->id,
            'Subscription status changed',
            "Your gym subscription status is now {$status}.",
            $status === 'suspended' || $status === 'expired' ? 'warning' : 'success',
            is_saas() ? route('subscription.index') : null
        );
    }

    public function membershipExpiringSoon(User $user, string $clientName, string $endDate): void
    {
        $this->toUser(
            $user,
            'Membership expiring',
            "The membership for {$clientName} expires on {$endDate}.",
            'warning',
            route('client.membership')
        );
    }

    public function paymentReceived(User $user, string $clientName, string $amount, string $paymentNo): void
    {
        $this->toUser(
            $user,
            'Payment received',
            "Payment {$paymentNo} of {$amount} received from {$clientName}.",
            'success',
            route('payments.show', ['payment' => $paymentNo])
        );
    }

    public function followupDue(User $user, string $clientName): void
    {
        $this->toUser(
            $user,
            'Follow-up due',
            "Follow-up scheduled for {$clientName}.",
            'info',
            route('followups.index')
        );
    }

    public function salaryProcessed(User $user, string $period): void
    {
        $this->toUser(
            $user,
            'Salary processed',
            "Your salary for {$period} has been processed. View and print your payslip.",
            'success',
            route('staff.my-payslips')
        );
    }

    public function appointmentReminder(User $user, string $clientName, string $date): void
    {
        $this->toUser(
            $user,
            'Appointment reminder',
            "Appointment with {$clientName} on {$date}.",
            'info',
            route('appointments.index')
        );
    }

    public function announcementPublished(User $user, string $title): void
    {
        $this->toUser(
            $user,
            'New announcement',
            $title,
            'info'
        );
    }
}
