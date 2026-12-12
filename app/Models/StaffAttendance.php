<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffAttendance extends Model
{
    protected $guarded = [];

    protected $table = 'staff_attendance';

    protected function casts(): array
    {
        return [
            'auto_checked_out' => 'boolean',
        ];
    }

    public function staff()
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
