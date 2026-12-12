<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class AutoCheckoutAttendance extends Command
{
    protected $signature = 'attendance:auto-checkout';

    protected $description = 'Close forgotten member and staff check-ins at each gym closing time';

    public function handle(AttendanceService $attendance): int
    {
        $result = $attendance->autoCheckOutAll();

        $this->info("Auto checked out {$result['members']} members and {$result['staff']} staff.");

        return self::SUCCESS;
    }
}
