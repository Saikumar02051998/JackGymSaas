<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Gym;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class AttendanceService
{
    public function __construct(protected NotificationService $notifications) {}

    public function checkInClient(Client $client, string $source = 'reception', ?string $notes = null): array
    {
        $today = now()->toDateString();

        $existing = Attendance::where('client_id', $client->id)
            ->whereDate('attendance_date', $today)
            ->first();

        if ($existing && $existing->check_in) {
            return ['success' => false, 'message' => "{$client->display_name} has already checked in today at {$existing->check_in}.", 'duplicate' => true];
        }

        $checkIn = now()->format('H:i');

        $record = $existing ?? new Attendance;

        $record->fill([
            'gym_id' => $client->gym_id,
            'client_id' => $client->id,
            'attendance_date' => $today,
            'check_in' => $checkIn,
            'status' => 'present',
            'marked_by' => auth()->id(),
            'source' => $source,
            'notes' => $notes,
        ])->save();

        audit_log('attendance.checkin', 'attendance', $record->id, "Check-in for {$client->display_name}");

        $this->notifications->checkInRecorded($client, $record);

        return ['success' => true, 'record' => $record];
    }

    public function checkOutClient(Client $client, ?string $notes = null, string $source = 'manual'): array
    {
        $today = now()->toDateString();

        $record = Attendance::where('client_id', $client->id)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('check_in')
            ->first();

        if (! $record) {
            return ['success' => false, 'message' => 'No check-in found for today.', 'duplicate' => false];
        }

        if ($record->check_out) {
            return ['success' => false, 'message' => "{$client->display_name} has already checked out today at {$record->check_out}.", 'duplicate' => true];
        }

        $checkOut = now()->format('H:i');
        $record->update([
            'check_out' => $checkOut,
            'duration_minutes' => $this->diffMinutes($record->check_in, $checkOut),
            'check_out_source' => $source,
            'notes' => $notes ?? $record->notes,
        ]);

        audit_log('attendance.checkout', 'attendance', $record->id, "Check-out for {$client->display_name}");

        $this->notifications->checkOutRecorded($client, $record->fresh());

        return ['success' => true, 'record' => $record];
    }

    public function staffCheckIn(StaffProfile $staff): array
    {
        $today = now()->toDateString();

        $existing = StaffAttendance::where('staff_id', $staff->id)
            ->whereDate('attendance_date', $today)
            ->first();

        if ($existing && $existing->check_in) {
            return ['success' => false, 'message' => 'Already checked in today.', 'duplicate' => true];
        }

        $checkIn = now()->format('H:i');

        $record = $existing ?? new StaffAttendance;

        $record->fill([
            'gym_id' => $staff->gym_id,
            'staff_id' => $staff->id,
            'attendance_date' => $today,
            'check_in' => $checkIn,
            'status' => 'present',
            'marked_by' => auth()->id(),
        ])->save();

        audit_log('staff_attendance.checkin', 'staff_attendance', $record->id, "Staff check-in for {$staff->display_name}");

        return ['success' => true, 'record' => $record];
    }

    public function staffCheckOut(StaffProfile $staff): array
    {
        $today = now()->toDateString();

        $record = StaffAttendance::where('staff_id', $staff->id)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('check_in')
            ->first();

        if (! $record) {
            return ['success' => false, 'message' => 'No check-in found for today.', 'duplicate' => false];
        }

        if ($record->check_out) {
            return ['success' => false, 'message' => 'Already checked out today.', 'duplicate' => true];
        }

        $checkOut = now()->format('H:i');
        $record->update([
            'check_out' => $checkOut,
            'working_minutes' => $this->diffMinutes($record->check_in, $checkOut),
            'check_out_source' => 'manual',
        ]);

        audit_log('staff_attendance.checkout', 'staff_attendance', $record->id, "Staff check-out for {$staff->display_name}");

        return ['success' => true, 'record' => $record];
    }

    /**
     * Close every forgotten check-in of every gym. Run by the scheduler.
     *
     * @return array{members: int, staff: int}
     */
    public function autoCheckOutAll(?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $totals = ['members' => 0, 'staff' => 0];

        Gym::query()->each(function (Gym $gym) use ($now, &$totals) {
            $result = $this->autoCheckOutForGym($gym, $now);
            $totals['members'] += $result['members'];
            $totals['staff'] += $result['staff'];
        });

        return $totals;
    }

    /**
     * Close forgotten check-ins of one gym. A member is closed when the gym
     * closing time has passed on that day, or when the day is already over.
     *
     * @return array{members: int, staff: int}
     */
    public function autoCheckOutForGym(Gym $gym, ?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $today = $now->toDateString();
        $closing = $this->closingTime($gym);
        $closingPassed = $now->format('H:i') >= $closing;

        $members = Attendance::where('gym_id', $gym->id)
            ->whereNotNull('check_in')
            ->whereNull('check_out')
            ->where(function ($query) use ($today, $closingPassed) {
                $query->whereDate('attendance_date', '<', $today);

                if ($closingPassed) {
                    $query->orWhereDate('attendance_date', $today);
                }
            })
            ->get();

        foreach ($members as $record) {
            $checkOut = $this->autoCheckOutTime((string) $record->check_in, $closing);

            $record->update([
                'check_out' => $checkOut,
                'duration_minutes' => $this->diffMinutes((string) $record->check_in, $checkOut),
                'auto_checked_out' => true,
                'check_out_source' => 'auto',
                'notes' => $this->autoNote($record->notes, $checkOut),
            ]);

            audit_log('attendance.auto_checkout', 'attendance', $record->id, "Auto check-out for client #{$record->client_id} at {$checkOut}");
        }

        $staff = StaffAttendance::where('gym_id', $gym->id)
            ->whereNotNull('check_in')
            ->whereNull('check_out')
            ->where(function ($query) use ($today, $closingPassed) {
                $query->whereDate('attendance_date', '<', $today);

                if ($closingPassed) {
                    $query->orWhereDate('attendance_date', $today);
                }
            })
            ->get();

        foreach ($staff as $record) {
            $checkOut = $this->autoCheckOutTime((string) $record->check_in, $closing);

            $record->update([
                'check_out' => $checkOut,
                'working_minutes' => $this->diffMinutes((string) $record->check_in, $checkOut),
                'auto_checked_out' => true,
                'check_out_source' => 'auto',
            ]);

            audit_log('staff_attendance.auto_checkout', 'staff_attendance', $record->id, "Auto check-out for staff #{$record->staff_id} at {$checkOut}");
        }

        $this->notifications->autoCheckedOut($gym, $members->count(), $staff->count());

        return ['members' => $members->count(), 'staff' => $staff->count()];
    }

    private function closingTime(Gym $gym): string
    {
        $value = (string) $gym->setting('closing_time', '22:00');

        return preg_match('/^\d{2}:\d{2}/', $value) ? substr($value, 0, 5) : '22:00';
    }

    /**
     * The auto check-out time is the gym closing time. If a member checked in
     * after closing time, the visit closes at the end of that day.
     */
    private function autoCheckOutTime(string $checkIn, string $closing): string
    {
        $checkIn = substr($checkIn, 0, 5);

        return $checkIn < $closing ? $closing : '23:59';
    }

    private function autoNote(?string $notes, string $checkOut): string
    {
        $line = "Auto check-out at {$checkOut} (forgot to check out).";

        return $notes ? $notes."\n".$line : $line;
    }

    private function diffMinutes(string $start, string $end): int
    {
        $startTime = strtotime($start);
        $endTime = strtotime($end);

        return (int) round(($endTime - $startTime) / 60);
    }
}
