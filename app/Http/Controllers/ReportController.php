<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(protected ReportService $reports) {}

    public function clients(Request $request)
    {
        $report = $this->reports->clientReport($request->input('from'), $request->input('to'));

        return view('reports.clients', ['report' => $report]);
    }

    public function attendance(Request $request)
    {
        $report = $this->reports->attendanceReport($request->input('from'), $request->input('to'));

        return view('reports.attendance', ['report' => $report]);
    }

    public function finance(Request $request)
    {
        $revenue = $this->reports->revenueReport($request->input('from'), $request->input('to'));
        $expenses = $this->reports->expenseReport($request->input('from'), $request->input('to'));

        $net = (float) $revenue['total_revenue'] - (float) $expenses['total_expenses'];

        return view('reports.finance', compact('revenue', 'expenses', 'net'));
    }

    public function staff(Request $request)
    {
        $report = $this->reports->staffAttendanceReport($request->input('from'), $request->input('to'));

        return view('reports.staff', ['report' => $report]);
    }

    public function leads(Request $request)
    {
        $report = $this->reports->leadReport($request->input('from'), $request->input('to'));

        return view('reports.leads', ['report' => $report]);
    }
}
