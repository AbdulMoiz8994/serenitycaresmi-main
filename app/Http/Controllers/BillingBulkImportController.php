<?php

namespace App\Http\Controllers;

use App\Services\SigmaBulkImportService;
use Illuminate\Http\Request;

/**
 * Handles the "Import Sigma / EOB (bulk)" upload on the Billing & Claims page.
 * Delegates parsing + matching + payment-posting to SigmaBulkImportService and
 * redirects back with a summary flash message (matched / posted / unmatched).
 */
class BillingBulkImportController extends Controller
{
    public function store(Request $request, SigmaBulkImportService $service)
    {
        $request->validate([
            // Board UI uses "file"; classic modal uses "report".
            'file' => ['required_without:report', 'nullable', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls,pdf'],
            'report' => ['required_without:file', 'nullable', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls,pdf'],
        ]);

        $orgId = optional($request->user())->organization_id;
        $upload = $request->file('file') ?: $request->file('report');

        try {
            $summary = $service->import($upload, $orgId);
        } catch (\Throwable $e) {
            return back()->with('billing_import_error', 'Could not read that file: '.$e->getMessage());
        }

        return back()->with('billing_import', $summary['message']);
    }
}
