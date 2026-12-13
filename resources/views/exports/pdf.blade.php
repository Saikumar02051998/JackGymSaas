<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { margin: 0 0 2px; font-size: 16px; }
        .muted { color: #6b7280; }
        .header { border-bottom: 2px solid #d4af37; padding-bottom: 8px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #f3f4f6; text-align: left; font-size: 8px; text-transform: uppercase; letter-spacing: .04em; padding: 5px 6px; border-bottom: 1px solid #d1d5db; }
        tbody td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #fafafa; }
        .footer { margin-top: 10px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title }}</h1>
        <p class="muted" style="margin:0;">
            {{ $gymName }}
            @if ($period)
                &middot; {{ $period }}
            @endif
            &middot; {{ $rowCount }} {{ \Illuminate\Support\Str::plural('row', $rowCount) }}
        </p>
    </div>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach (array_values($row) as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="muted">No records for this export.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="footer">
        Generated {{ $generatedAt }}.
        @if ($truncated)
            Only the first {{ $rowCount }} rows are included. Narrow the dates to see the rest.
        @endif
    </p>
</body>
</html>
