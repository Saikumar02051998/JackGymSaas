<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\PaymentTransaction;

class MoneyCalculator
{
    /**
     * Plan price, discount and tax. Tax is included in the price (never added).
     */
    public function payable(float $price, float $discount = 0): array
    {
        $price = round(max($price, 0), 2);
        $discount = round(min(max($discount, 0), $price), 2);
        $total = round($price - $discount, 2);

        return [
            'amount' => $price,
            'discount' => $discount,
            'tax' => $this->includedTax($total),
            'total' => $total,
        ];
    }

    public function planPayable(MembershipPlan $plan, ?float $discount = null): array
    {
        return $this->payable((float) $plan->price, $discount ?? (float) $plan->discount);
    }

    /**
     * Tax part of an inclusive total. The customer pays the same total.
     */
    public function includedTax(float $total): float
    {
        $percent = (float) gym_setting('tax_percent', 0);

        if ($percent <= 0 || $total <= 0) {
            return 0.0;
        }

        return round($total - ($total * 100 / (100 + $percent)), 2);
    }

    public function paymentNet(float $amount, float $discount = 0): float
    {
        return round(max(0, $amount - $discount), 2);
    }

    public function refunded(Payment $payment): float
    {
        return round((float) $payment->transactions()
            ->whereIn('transaction_type', ['refund', 'partial_refund'])
            ->where('status', 'success')
            ->sum('amount'), 2);
    }

    public function refundable(Payment $payment): float
    {
        return round(max(0, (float) $payment->final_amount - $this->refunded($payment)), 2);
    }

    public function paidForMembership(Membership $membership): float
    {
        $paid = (float) Payment::where('membership_id', $membership->id)
            ->whereIn('status', ['success', 'refunded', 'partially_refunded'])
            ->sum('final_amount');

        $refunded = (float) PaymentTransaction::whereHas('payment', fn ($query) => $query->where('membership_id', $membership->id))
            ->whereIn('transaction_type', ['refund', 'partial_refund'])
            ->where('status', 'success')
            ->sum('amount');

        return round(max(0, $paid - $refunded), 2);
    }

    public function outstanding(Membership $membership): float
    {
        return round(max(0, (float) $membership->final_amount - $this->paidForMembership($membership)), 2);
    }

    public function membershipStatus(Membership $membership): string
    {
        if ((float) $membership->final_amount <= 0) {
            return 'free';
        }

        $paid = $this->paidForMembership($membership);

        if ($paid + 0.009 >= (float) $membership->final_amount) {
            return 'paid';
        }

        return $paid > 0 ? 'partially_paid' : 'pending';
    }
}
