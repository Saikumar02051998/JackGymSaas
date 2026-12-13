<?php

namespace App\Console\Commands;

use App\Models\Membership;
use App\Models\Payment;
use App\Services\MoneyCalculator;
use Illuminate\Console\Command;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--apply : Write the corrected payment status to the database}';

    protected $description = 'Report membership payment status that does not match the payments, and fix it when asked.';

    public function handle(MoneyCalculator $money): int
    {
        $wrong = [];
        $checked = 0;

        foreach (Membership::withTrashed()->cursor() as $membership) {
            $checked++;
            $expected = $money->membershipStatus($membership);

            if ($membership->payment_status !== $expected) {
                $wrong[] = [
                    $membership->id,
                    $membership->membership_no,
                    $membership->payment_status,
                    $expected,
                    number_format($membership->final_amount, 2, '.', ''),
                    number_format($money->paidForMembership($membership), 2, '.', ''),
                ];
            }
        }

        $this->info("Checked {$checked} memberships. Wrong payment status: ".count($wrong).'.');

        if ($wrong) {
            $this->table(
                ['ID', 'Membership', 'Now', 'Should be', 'Total', 'Paid'],
                array_slice($wrong, 0, 50)
            );
        }

        $unpaidActive = Membership::where('status', 'active')
            ->where('final_amount', '>', 0)
            ->whereDoesntHave('payments', fn ($query) => $query->where('status', 'success'))
            ->count();

        $stale = Payment::whereIn('status', ['pending', 'processing'])
            ->where('payment_date', '<', now()->subDays(30)->toDateString())
            ->count();

        $overRefunded = 0;

        foreach (Payment::with('transactions')->whereIn('status', ['refunded', 'partially_refunded'])->cursor() as $payment) {
            if ($money->refunded($payment) > (float) $payment->final_amount + 0.01) {
                $overRefunded++;
            }
        }

        $this->line("Active memberships with no successful payment: {$unpaidActive}");
        $this->line("Pending gateway payments older than 30 days: {$stale}");
        $this->line("Payments refunded above their total: {$overRefunded}");

        if (! $this->option('apply')) {
            $this->comment('Dry run only. Add --apply to write the corrected payment status.');

            return self::SUCCESS;
        }

        $updated = 0;

        foreach ($wrong as [$id, , , $expected]) {
            Membership::withTrashed()->whereKey($id)->update(['payment_status' => $expected]);
            $updated++;
        }

        $this->info("Updated {$updated} memberships.");

        return self::SUCCESS;
    }
}
