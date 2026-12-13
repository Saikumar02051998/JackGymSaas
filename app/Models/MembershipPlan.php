<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MembershipPlan extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'price' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'final_amount' => 'decimal:2',
        ];
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * The plan price includes tax. Tax is a printed part of the price,
     * so it never makes the customer pay more.
     */
    public function recalcFinalAmount(): void
    {
        $this->discount = min($this->discount, $this->price);
        $total = round($this->price - $this->discount, 2);
        $percent = (float) gym_setting('tax_percent', 0);

        $this->tax = $percent > 0 && $total > 0
            ? round($total - ($total * 100 / (100 + $percent)), 2)
            : 0;

        $this->final_amount = $total;
    }
}
