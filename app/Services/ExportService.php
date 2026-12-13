<?php

namespace App\Services;

use App\Exports\TableExport;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class ExportService
{
    /** Rows per file. A big export is cut here, never silently. */
    public const MAX_ROWS = 5000;

    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    /** Staff exports: module => [label, permission]. */
    public const MODULES = [
        'clients' => ['label' => 'Clients', 'permission' => 'clients.view'],
        'memberships' => ['label' => 'Memberships', 'permission' => 'memberships.view'],
        'payments' => ['label' => 'Payments', 'permission' => 'payments.view'],
        'invoices' => ['label' => 'Invoices', 'permission' => 'invoices.view'],
        'expenses' => ['label' => 'Expenses', 'permission' => 'expenses.view'],
        'attendance' => ['label' => 'Member Attendance', 'permission' => 'attendance.view'],
        'staff-attendance' => ['label' => 'Staff Attendance', 'permission' => 'attendance.staff'],
        'leads' => ['label' => 'Leads', 'permission' => 'leads.view'],
        'staff' => ['label' => 'Staff', 'permission' => 'staff.view'],
        'finance' => ['label' => 'Finance', 'permission' => 'reports.view'],
    ];

    /** Client portal exports: module => label. A client only sees own rows. */
    public const CLIENT_MODULES = [
        'payments' => 'My Payments',
        'invoices' => 'My Invoices',
        'attendance' => 'My Attendance',
    ];

    public function canExport(string $module, ?object $user): bool
    {
        $config = self::MODULES[$module] ?? null;

        return $config !== null
            && $user !== null
            && $user->hasPermission($config['permission']);
    }

    public function clientCanExport(string $module): bool
    {
        return array_key_exists($module, self::CLIENT_MODULES);
    }

    public function download(string $module, string $format, array $filters, ?int $clientId = null): SymfonyResponse
    {
        $data = $this->table($module, $filters, $clientId);
        $filename = $this->filename($module, $format, $clientId !== null);

        return match ($format) {
            'xlsx' => Excel::download(new TableExport($data['columns'], $this->protect($data['rows'])), $filename),
            'pdf' => $this->pdf($data, $filename),
            default => $this->csv($data, $filename),
        };
    }

    /**
     * @return array{title: string, columns: array, rows: array, truncated: bool, period: ?string}
     */
    public function table(string $module, array $filters, ?int $clientId = null): array
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $data = match ($module) {
            'clients' => $this->clientsTable($filters),
            'memberships' => $this->membershipsTable($filters),
            'payments' => $this->paymentsTable($filters, $clientId),
            'invoices' => $this->invoicesTable($filters, $clientId),
            'expenses' => $this->expensesTable($filters),
            'attendance' => $this->attendanceTable($filters, $clientId),
            'staff-attendance' => $this->staffAttendanceTable($filters),
            'leads' => $this->leadsTable($filters),
            'staff' => $this->staffTable($filters),
            'finance' => $this->financeTable($filters),
            default => abort(404),
        };

        $data['title'] = $clientId !== null
            ? (self::CLIENT_MODULES[$module] ?? $data['title'])
            : (self::MODULES[$module]['label'] ?? $data['title']);
        $data['period'] = $this->period($from, $to);

        return $data;
    }

    public function filename(string $module, string $format, bool $isClient = false): string
    {
        $prefix = $isClient ? 'my-'.$module : $module;

        return $prefix.'-'.now()->format('Y-m-d').'.'.$format;
    }

    private function clientsTable(array $filters): array
    {
        $query = Client::with(['user', 'activeMembership.plan'])->where('gym_id', current_gym()?->id);

        $this->applyStatus($query, $filters);
        $this->applyRange($query, 'joining_date', $filters);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search) {
                $q->where('member_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $rows = $query->orderByDesc('joining_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Clients',
            'columns' => ['Member ID', 'Name', 'Email', 'Phone', 'Gender', 'Joined', 'Plan', 'Expiry', 'Status'],
            'rows' => $rows->take(self::MAX_ROWS)->map(fn (Client $client) => [
                $client->member_id,
                $client->user?->name,
                $client->user?->email,
                $client->phone,
                ucfirst((string) $client->gender),
                $this->date($client->joining_date),
                $client->activeMembership?->plan?->name,
                $this->date($client->activeMembership?->end_date),
                $client->status,
            ])->all(),
        ], $rows->count());
    }

    private function membershipsTable(array $filters): array
    {
        $query = Membership::with(['client.user', 'plan'])->where('gym_id', current_gym()?->id);

        $this->applyStatus($query, $filters);
        $this->applyRange($query, 'start_date', $filters);

        $memberships = $query->orderByDesc('start_date')->take(self::MAX_ROWS + 1)->get();
        $ids = $memberships->take(self::MAX_ROWS)->pluck('id');

        $paid = Payment::whereIn('membership_id', $ids)
            ->whereIn('status', ['success', 'refunded', 'partially_refunded'])
            ->groupBy('membership_id')
            ->selectRaw('membership_id, SUM(final_amount) as total')
            ->pluck('total', 'membership_id');

        $refunded = PaymentTransaction::query()
            ->join('payments', 'payments.id', '=', 'payment_transactions.payment_id')
            ->whereIn('payments.membership_id', $ids)
            ->whereIn('payment_transactions.transaction_type', ['refund', 'partial_refund'])
            ->where('payment_transactions.status', 'success')
            ->groupBy('payments.membership_id')
            ->selectRaw('payments.membership_id as membership_id, SUM(payment_transactions.amount) as total')
            ->pluck('total', 'membership_id');

        $rows = $memberships->take(self::MAX_ROWS)->map(function (Membership $membership) use ($paid, $refunded) {
            $netPaid = round(max(0, (float) ($paid[$membership->id] ?? 0) - (float) ($refunded[$membership->id] ?? 0)), 2);
            $due = round(max(0, (float) $membership->final_amount - $netPaid), 2);

            return [
                $membership->membership_no,
                $membership->client?->display_name,
                $membership->client?->member_id,
                $membership->plan?->name,
                $this->date($membership->start_date),
                $this->date($membership->end_date),
                (float) $membership->final_amount,
                $netPaid,
                $due,
                $membership->payment_status,
                $membership->status,
            ];
        })->all();

        return $this->finish([
            'title' => 'Memberships',
            'columns' => ['Membership No', 'Client', 'Member ID', 'Plan', 'Start', 'End', 'Final Amount', 'Paid', 'Due', 'Payment Status', 'Status'],
            'rows' => $rows,
        ], $memberships->count());
    }

    private function paymentsTable(array $filters, ?int $clientId): array
    {
        $query = Payment::with(['client.user', 'plan']);

        if ($clientId !== null) {
            $query->where('client_id', $clientId);
        } else {
            $query->where('gym_id', current_gym()?->id);
        }

        $this->applyStatus($query, $filters);
        $this->applyRange($query, 'payment_date', $filters);

        if (! empty($filters['method']) && $filters['method'] !== 'all') {
            $query->where('payment_method', $filters['method']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search) {
                $q->where('payment_no', 'like', "%{$search}%")
                    ->orWhereHas('client.user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $payments = $query->orderByDesc('payment_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Payments',
            'columns' => ['Payment No', 'Date', 'Client', 'Plan', 'Method', 'Amount', 'Discount', 'Tax Included', 'Total', 'Status', 'Transaction ID'],
            'rows' => $payments->take(self::MAX_ROWS)->map(fn (Payment $payment) => [
                $payment->payment_no,
                $this->date($payment->payment_date),
                $payment->client?->display_name,
                $payment->plan?->name,
                $payment->payment_method,
                (float) $payment->amount,
                (float) $payment->discount,
                (float) $payment->tax,
                (float) $payment->final_amount,
                $payment->status,
                $payment->transaction_id,
            ])->all(),
        ], $payments->count());
    }

    private function invoicesTable(array $filters, ?int $clientId): array
    {
        $query = Invoice::with(['client.user']);

        if ($clientId !== null) {
            $query->where('client_id', $clientId);
        } else {
            $query->where('gym_id', current_gym()?->id);
        }

        $this->applyStatus($query, $filters);
        $this->applyRange($query, 'invoice_date', $filters);

        $invoices = $query->orderByDesc('invoice_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Invoices',
            'columns' => ['Invoice No', 'Date', 'Due Date', 'Client', 'Subtotal', 'Discount', 'Tax', 'Grand Total', 'Status'],
            'rows' => $invoices->take(self::MAX_ROWS)->map(fn (Invoice $invoice) => [
                $invoice->invoice_no,
                $this->date($invoice->invoice_date),
                $this->date($invoice->due_date),
                $invoice->client?->display_name,
                (float) $invoice->subtotal,
                (float) $invoice->discount,
                (float) $invoice->tax,
                (float) $invoice->grand_total,
                $invoice->status,
            ])->all(),
        ], $invoices->count());
    }

    private function expensesTable(array $filters): array
    {
        $query = Expense::with('category')->where('gym_id', current_gym()?->id);

        $this->applyRange($query, 'expense_date', $filters);

        $expenses = $query->orderByDesc('expense_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Expenses',
            'columns' => ['Date', 'Category', 'Vendor', 'Description', 'Amount'],
            'rows' => $expenses->take(self::MAX_ROWS)->map(fn (Expense $expense) => [
                $this->date($expense->expense_date),
                $expense->category?->name,
                $expense->vendor,
                $expense->description,
                (float) $expense->amount,
            ])->all(),
        ], $expenses->count());
    }

    private function attendanceTable(array $filters, ?int $clientId): array
    {
        $query = Attendance::with('client.user');

        if ($clientId !== null) {
            $query->where('client_id', $clientId);
        } else {
            $query->where('gym_id', current_gym()?->id);
        }

        $this->applyRange($query, 'attendance_date', $filters);

        $records = $query->orderByDesc('attendance_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Attendance',
            'columns' => ['Date', 'Member ID', 'Client', 'Check In', 'Check Out', 'Duration (min)'],
            'rows' => $records->take(self::MAX_ROWS)->map(fn (Attendance $record) => [
                $this->date($record->attendance_date),
                $record->client?->member_id,
                $record->client?->display_name,
                $record->check_in,
                $record->check_out,
                $record->duration_minutes,
            ])->all(),
        ], $records->count());
    }

    private function staffAttendanceTable(array $filters): array
    {
        $query = StaffAttendance::with('staff.user')->where('gym_id', current_gym()?->id);

        $this->applyStatus($query, $filters);
        $this->applyRange($query, 'attendance_date', $filters);

        $records = $query->orderByDesc('attendance_date')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Staff Attendance',
            'columns' => ['Date', 'Employee ID', 'Staff', 'Check In', 'Check Out', 'Working Minutes', 'Late', 'Status'],
            'rows' => $records->take(self::MAX_ROWS)->map(fn (StaffAttendance $record) => [
                $this->date($record->attendance_date),
                $record->staff?->employee_id,
                $record->staff?->user?->name,
                $record->check_in,
                $record->check_out,
                $record->working_minutes,
                $record->is_late ? 'Yes' : 'No',
                $record->status,
            ])->all(),
        ], $records->count());
    }

    private function leadsTable(array $filters): array
    {
        $query = Lead::with('assignedTo')->where('gym_id', current_gym()?->id);

        $this->applyStatus($query, $filters);

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        $leads = $query->orderByDesc('created_at')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Leads',
            'columns' => ['Name', 'Phone', 'Email', 'Source', 'Status', 'Assigned To', 'Created'],
            'rows' => $leads->take(self::MAX_ROWS)->map(fn (Lead $lead) => [
                $lead->name,
                $lead->phone,
                $lead->email,
                $lead->source,
                $lead->status,
                $lead->assignedTo?->name,
                $this->date($lead->created_at),
            ])->all(),
        ], $leads->count());
    }

    private function staffTable(array $filters): array
    {
        $query = StaffProfile::with('user')->where('gym_id', current_gym()?->id);

        $this->applyStatus($query, $filters);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search) {
                $q->where('employee_id', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $staff = $query->orderBy('id')->take(self::MAX_ROWS + 1)->get();

        return $this->finish([
            'title' => 'Staff',
            'columns' => ['Employee ID', 'Name', 'Email', 'Phone', 'Designation', 'Joining Date', 'Salary Type', 'Basic Salary', 'Status'],
            'rows' => $staff->take(self::MAX_ROWS)->map(fn (StaffProfile $profile) => [
                $profile->employee_id,
                $profile->user?->name,
                $profile->user?->email,
                $profile->user?->phone,
                $profile->designation,
                $this->date($profile->joining_date),
                $profile->salary_type,
                (float) $profile->basic_salary,
                $profile->status,
            ])->all(),
        ], $staff->count());
    }

    private function financeTable(array $filters): array
    {
        $gymId = current_gym()?->id;

        $payments = Payment::with(['client.user', 'plan'])
            ->where('gym_id', $gymId)
            ->whereIn('status', ['success', 'partially_refunded', 'refunded']);
        $this->applyRange($payments, 'payment_date', $filters);

        $expenses = Expense::with('category')->where('gym_id', $gymId);
        $this->applyRange($expenses, 'expense_date', $filters);

        $rows = collect();

        foreach ($payments->take(self::MAX_ROWS + 1)->get() as $payment) {
            $rows->push([
                'date' => (string) $payment->payment_date,
                'cells' => [
                    'Income',
                    $this->date($payment->payment_date),
                    $payment->payment_no,
                    $payment->client?->display_name,
                    $payment->plan?->name,
                    $payment->payment_method,
                    (float) $payment->final_amount,
                    $payment->status,
                ],
            ]);
        }

        foreach ($expenses->take(self::MAX_ROWS + 1)->get() as $expense) {
            $rows->push([
                'date' => (string) $expense->expense_date,
                'cells' => [
                    'Expense',
                    $this->date($expense->expense_date),
                    null,
                    $expense->vendor,
                    $expense->category?->name,
                    null,
                    -(float) $expense->amount,
                    null,
                ],
            ]);
        }

        $sorted = $rows->sortByDesc('date')->values();
        $total = round($sorted->sum(fn (array $row) => (float) $row['cells'][6]), 2);

        $body = $sorted->take(self::MAX_ROWS)->map(function (array $row) {
            $cells = $row['cells'];

            return [
                $cells[0], $cells[1], $cells[2], $cells[3], $cells[4], $cells[5], $cells[6], $cells[7],
            ];
        })->all();

        $body[] = [null, null, null, null, null, 'Net', $total, null];

        return $this->finish([
            'title' => 'Finance',
            'columns' => ['Type', 'Date', 'Reference', 'Party', 'Detail', 'Method', 'Amount', 'Status'],
            'rows' => $body,
        ], $sorted->count());
    }

    private function finish(array $data, int $found): array
    {
        $data['truncated'] = $found > self::MAX_ROWS;

        return $data;
    }

    private function applyRange(Builder $query, string $column, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }

    private function applyStatus(Builder $query, array $filters): void
    {
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    private function period(?string $from, ?string $to): ?string
    {
        if (! $from && ! $to) {
            return null;
        }

        $parts = [];

        if ($from) {
            $parts[] = 'from '.Carbon::parse($from)->format('d M Y');
        }

        if ($to) {
            $parts[] = 'to '.Carbon::parse($to)->format('d M Y');
        }

        return implode(' ', $parts);
    }

    /**
     * Stop a spreadsheet from running a cell as a formula.
     */
    private function protect(array $rows): array
    {
        return array_map(fn (array $row) => array_map(function ($value) {
            if (! is_string($value) || $value === '') {
                return $value;
            }

            $first = $value[0];

            return in_array($first, ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
        }, array_values($row)), $rows);
    }

    private function csv(array $data, string $filename): SymfonyResponse
    {
        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $data['columns']);

            foreach ($this->protect($data['rows']) as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function pdf(array $data, string $filename): SymfonyResponse
    {
        $gym = current_gym();

        return Pdf::loadView('exports.pdf', [
            'title' => $data['title'],
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'gymName' => $gym?->name ?? brand_name(),
            'period' => $data['period'],
            'rowCount' => count($data['rows']),
            'truncated' => $data['truncated'],
            'generatedAt' => now()->format('d M Y H:i'),
        ])->setPaper('a4', 'landscape')->download($filename);
    }
}
