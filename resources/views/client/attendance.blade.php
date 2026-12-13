<x-layouts.app
    title="My Attendance"
    description="Track your check-ins and gym visits."
    :breadcrumbs="[['label' => 'My Attendance']]">

    <x-slot name="actions">
        <x-export-dropdown module="attendance" client :filters="request()->only(['from', 'to'])" />
    </x-slot>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
        <x-stat label="Total Visits" :value="$stats['total']" icon="calendar-check" />
        <x-stat label="This Month" :value="$stats['this_month']" icon="trending-up" />
        <x-stat label="Avg. Duration" :value="$stats['avg_duration'] . ' min'" icon="clock" />
    </div>

    <x-card title="Today's Visit" class="mt-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                @if ($todayRecord)
                    <p class="text-sm font-bold text-ink-900 dark:text-white">
                        Checked in at {{ $todayRecord->check_in ?? '—' }}
                        @if ($todayRecord->check_out)
                            · Checked out at {{ $todayRecord->check_out }}
                        @endif
                    </p>
                    <p class="mt-0.5 text-xs text-ink-400">
                        {{ $todayRecord->duration_minutes ? $todayRecord->duration_minutes . ' minutes in the gym' : 'Visit in progress' }}
                    </p>
                @else
                    <p class="text-sm font-bold text-ink-900 dark:text-white">You have not checked in today</p>
                    <p class="mt-0.5 text-xs text-ink-400">Use the buttons to record your arrival and departure.</p>
                @endif
            </div>

            <div>
                @if (! $todayRecord || ! $todayRecord->check_in)
                    <form method="POST" action="{{ route('client.attendance.check-in') }}" data-ajax-form>
                        @csrf
                        <button type="submit" class="btn-primary">
                            <x-icon name="check" class="size-4" />
                            Check in
                        </button>
                    </form>
                @elseif (! $todayRecord->check_out)
                    <form method="POST" action="{{ route('client.attendance.check-out') }}" data-ajax-form>
                        @csrf
                        <button type="submit" class="btn-dark">
                            <x-icon name="logout" class="size-4" />
                            Check out
                        </button>
                    </form>
                @else
                    <span class="badge-green badge">Visit complete</span>
                @endif
            </div>
        </div>
    </x-card>

    <x-card title="Attendance Records" class="mt-6">
        <form method="GET" action="{{ route('client.attendance') }}" class="mb-4 grid gap-4 sm:grid-cols-3 sm:items-end" data-ajax-form>
            <x-input name="from" label="From Date" type="date" value="{{ request('from') }}" />
            <x-input name="to" label="To Date" type="date" value="{{ request('to') }}" />
            <div class="flex gap-2">
                <x-button type="submit">
                    <x-icon name="search" class="size-4" />
                    Filter
                </x-button>
                @if (request()->has('from') || request()->has('to'))
                    <x-button href="{{ route('client.attendance') }}" variant="outline" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($records->isEmpty())
            <x-empty-state icon="calendar-check" title="No attendance records" message="Your check-ins will appear here once you start visiting the gym." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-ink-100 text-xs uppercase tracking-wider text-ink-400 dark:border-ink-800">
                            <th class="px-5 py-3 font-semibold">Date</th>
                            <th class="px-5 py-3 font-semibold">Check-in</th>
                            <th class="px-5 py-3 font-semibold">Check-out</th>
                            <th class="px-5 py-3 font-semibold">Duration</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Source</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100 dark:divide-ink-800">
                        @foreach ($records as $record)
                            <tr>
                                <td class="px-5 py-3 font-semibold text-ink-900 dark:text-white">{{ \Carbon\Carbon::parse($record->attendance_date)->format('d M Y') }}</td>
                                <td class="px-5 py-3">{{ $record->check_in ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    {{ $record->check_out ?? '—' }}
                                    @if ($record->auto_checked_out)
                                        <span class="ml-1 text-xs font-semibold text-amber-600 dark:text-amber-400">auto</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">{{ $record->duration_minutes ? $record->duration_minutes . ' min' : '—' }}</td>
                                <td class="px-5 py-3">
                                    <x-badge :color="match($record->status) { 'present' => 'green', 'late' => 'amber', 'left_early' => 'blue', 'absent' => 'red', default => 'gray' }">{{ ucfirst(str_replace('_', ' ', $record->status)) }}</x-badge>
                                    @if ($record->auto_checked_out)
                                        <x-badge color="amber" title="Closed by the system at gym closing time">Auto-checkout</x-badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-ink-600 dark:text-ink-300">{{ ucfirst(str_replace('_', ' ', $record->source)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pagination :model="$records" />
        @endif
    </x-card>
</x-layouts.app>
