<?php

namespace App\Http\Controllers;

use App\Services\ExportService;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function __construct(protected ExportService $exports) {}

    public function download(Request $request, string $module, string $format)
    {
        abort_unless(array_key_exists($module, ExportService::MODULES), 404);
        abort_unless($this->exports->canExport($module, $request->user()), 403);
        abort_unless(in_array($format, ExportService::FORMATS, true), 404);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'max:30'],
            'method' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        audit_log('export.downloaded', 'exports', null, 'Exported '.$module.' as '.$format);

        return $this->exports->download($module, $format, $filters);
    }
}
