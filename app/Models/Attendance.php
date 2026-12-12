<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = [];

    protected $table = 'attendance';

    protected function casts(): array
    {
        return [
            'auto_checked_out' => 'boolean',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function isAutoCheckedOut(): bool
    {
        return (bool) $this->auto_checked_out;
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
