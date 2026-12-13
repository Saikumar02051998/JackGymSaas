<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\ExportService;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function __construct(protected ExportService $exports) {}

    public function download(Request $request, string $module, string $format)
    {
        $client = $request->user()->clientProfile;

        abort_unless($client, 404);
        abort_unless($this->exports->clientCanExport($module), 404);
        abort_unless(in_array($format, ExportService::FORMATS, true), 404);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return $this->exports->download($module, $format, $filters, $client->id);
    }
}
