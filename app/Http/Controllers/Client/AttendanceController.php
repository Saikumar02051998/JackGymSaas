<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\AttendanceService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $client = auth()->user()->clientProfile;

        $query = $client->attendance()->orderByDesc('attendance_date');

        if ($request->filled('from')) {
            $query->whereDate('attendance_date', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('attendance_date', '<=', $request->input('to'));
        }

        $records = $query->paginate(20)->withQueryString();

        $todayRecord = $client->attendance()
            ->whereDate('attendance_date', now()->toDateString())
            ->first();

        $stats = [
            'total' => $client->attendance()->count(),
            'this_month' => $client->attendance()
                ->whereBetween('attendance_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->count(),
            'avg_duration' => (int) round($client->attendance()->avg('duration_minutes') ?? 0),
        ];

        return view('client.attendance', compact('records', 'stats', 'todayRecord'));
    }

    public function checkIn()
    {
        $client = auth()->user()->clientProfile;
        abort_unless($client, 404, 'No client profile found.');

        $result = app(AttendanceService::class)->checkInClient($client, 'self', 'Self check-in from client portal');

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', 'Checked in at ' . now()->format('h:i A') . '.');
    }

    public function checkOut()
    {
        $client = auth()->user()->clientProfile;
        abort_unless($client, 404, 'No client profile found.');

        $result = app(AttendanceService::class)->checkOutClient($client, 'Self check-out from client portal');

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', 'Checked out at ' . now()->format('h:i A') . '.');
    }
}
