<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\StaffAttendance;
use Carbon\Carbon;

class ReportService
{
    public function clientReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        return [
            'total_clients' => Client::where('gym_id', $gymId)->count(),
            'new_clients' => Client::where('gym_id', $gymId)
                ->whereBetween('joining_date', [$from->toDateString(), $to->toDateString()])->count(),
            'active_members' => Membership::where('gym_id', $gymId)->where('status', 'active')
                ->whereDate('end_date', '>=', now()->toDateString())->count(),
            'expired_members' => Membership::where('gym_id', $gymId)->where('status', 'expired')->count(),
            'inactive_clients' => Client::where('gym_id', $gymId)->where('status', 'inactive')->count(),
            'recent_clients' => Client::with(['user', 'activeMembership'])
                ->where('gym_id', $gymId)
                ->whereBetween('joining_date', [$from->toDateString(), $to->toDateString()])
                ->orderByDesc('joining_date')->paginate(15),
        ];
    }

    public function revenueReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        $payments = Payment::with(['client.user', 'plan'])
            ->where('gym_id', $gymId)
            ->whereIn('status', ['success', 'refunded', 'partially_refunded'])
            ->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('payment_date');

        // Refunds count on the day they happen, not on the payment day.
        $refunds = PaymentTransaction::query()
            ->join('payments', 'payments.id', '=', 'payment_transactions.payment_id')
            ->where('payments.gym_id', $gymId)
            ->whereIn('payment_transactions.transaction_type', ['refund', 'partial_refund'])
            ->where('payment_transactions.status', 'success')
            ->whereBetween('payment_transactions.created_at', [$from->startOfDay(), $to->endOfDay()]);

        $refundByMethod = (clone $refunds)
            ->selectRaw('payments.payment_method as method, sum(payment_transactions.amount) as total')
            ->groupBy('payments.payment_method')
            ->pluck('total', 'method');

        $gross = (float) (clone $payments)->sum('final_amount');
        $refunded = (float) (clone $refunds)->sum('payment_transactions.amount');
        $advanceKept = (float) (clone $refunds)->sum('payment_transactions.advance_fee');

        $net = fn (string $method): float => round(
            (float) (clone $payments)->where('payment_method', $method)->sum('final_amount')
            - (float) ($refundByMethod[$method] ?? 0),
            2
        );

        $page = $payments->paginate(15);

        $refundMap = (clone $refunds)
            ->whereIn('payment_transactions.payment_id', $page->pluck('id'))
            ->selectRaw('payment_transactions.payment_id as payment_id, sum(payment_transactions.amount) as total')
            ->groupBy('payment_transactions.payment_id')
            ->pluck('total', 'payment_id');

        $page->getCollection()->each(
            fn (Payment $payment) => $payment->setAttribute('refunded_net', (float) ($refundMap[$payment->id] ?? 0))
        );

        return [
            'total_revenue' => round($gross - $refunded, 2),
            'gross_revenue' => round($gross, 2),
            'refunds' => round($refunded, 2),
            'advance_kept' => round($advanceKept, 2),
            'cash' => $net('cash'),
            'upi' => $net('upi'),
            'card' => $net('card'),
            'bank' => round($net('neft') + $net('bank_transfer'), 2),
            'razorpay' => round(
                (float) (clone $payments)->where('gateway', 'razorpay')->sum('final_amount')
                - (float) (clone $refunds)->where('payments.gateway', 'razorpay')->sum('payment_transactions.amount'),
                2
            ),
            'payment_count' => (clone $payments)->count(),
            'payments' => $page,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    public function expenseReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        $expenses = Expense::with('category')
            ->where('gym_id', $gymId)
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()]);

        return [
            'total_expenses' => (clone $expenses)->sum('amount'),
            'by_category' => (clone $expenses)
                ->selectRaw('category_id, SUM(amount) as total')
                ->groupBy('category_id')->with('category')->get()
                ->map(fn ($e) => ['category' => $e->category?->name ?? 'Unknown', 'total' => (float) $e->total]),
            'expenses' => $expenses->orderByDesc('expense_date')->paginate(15),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    public function attendanceReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        $records = Attendance::with('client.user')
            ->where('gym_id', $gymId)
            ->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('attendance_date');

        return [
            'total_visits' => (clone $records)->count(),
            'unique_clients' => (clone $records)->distinct('client_id')->count('client_id'),
            'avg_duration' => (int) round((clone $records)->avg('duration_minutes') ?? 0),
            'daily' => (clone $records)
                ->selectRaw('attendance_date, COUNT(*) as total')
                ->groupBy('attendance_date')->orderBy('attendance_date')->get(),
            'records' => $records->paginate(20),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    public function staffAttendanceReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        $records = StaffAttendance::with('staff.user')
            ->where('gym_id', $gymId)
            ->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('attendance_date');

        return [
            'records' => $records->paginate(20),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    public function leadReport(?string $from = null, ?string $to = null): array
    {
        $gymId = current_gym()?->id;
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now();

        $leads = Lead::where('gym_id', $gymId)
            ->whereBetween('created_at', [$from->startOfDay()->toDateTimeString(), $to->endOfDay()->toDateTimeString()]);

        $total = (clone $leads)->count();
        $converted = (clone $leads)->where('status', 'converted')->count();

        $bySource = (clone $leads)
            ->selectRaw("COALESCE(source, 'other') as source, COUNT(*) as total")
            ->groupBy('source')->get()
            ->map(fn ($l) => ['source' => $l->source, 'total' => $l->total]);

        return [
            'total_leads' => $total,
            'converted' => $converted,
            'conversion_rate' => $total > 0 ? round(($converted / $total) * 100, 1) : 0,
            'by_source' => $bySource,
            'leads' => Lead::with('assignedTo')
                ->where('gym_id', $gymId)
                ->whereBetween('created_at', [$from->startOfDay()->toDateTimeString(), $to->endOfDay()->toDateTimeString()])
                ->orderByDesc('created_at')->paginate(15),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }
}
