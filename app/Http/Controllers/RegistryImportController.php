<?php

namespace App\Http\Controllers;

use App\Services\RegistryCsvImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistryImportController extends Controller
{
    public function __construct(
        protected RegistryCsvImportService $imports
    ) {}

    public function index(Request $request)
    {
        $type = $request->query('type', 'clients');
        if (! isset(RegistryCsvImportService::TYPES[$type])) {
            $type = 'clients';
        }

        return view('pages.settings.registry-import', [
            'title' => 'CSV Import / Export',
            'settingsKey' => 'registry_import',
            'types' => RegistryCsvImportService::TYPES,
            'type' => $type,
            'selectionFields' => $this->imports->selectionFields($type),
            'fieldRequirements' => $this->imports->fieldRequirements($type),
            'result' => session('registry_import_result'),
        ]);
    }

    public function template(Request $request)
    {
        $type = $request->query('type', 'clients');
        if (! isset(RegistryCsvImportService::TYPES[$type])) {
            abort(404);
        }

        return $this->imports->template($type);
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(RegistryCsvImportService::TYPES))],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $user = $request->user();
        $organizationId = (int) ($user->organization_id ?: 1);
        $locationId = session('selected_location_id') ? (int) session('selected_location_id') : null;

        try {
            $result = $this->imports->import(
                $validated['type'],
                $request->file('file'),
                $organizationId,
                $locationId
            );
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['file' => $e->getMessage()]);
        }

        $label = RegistryCsvImportService::TYPES[$validated['type']];
        $msg = "{$label}: {$result['created']} created, {$result['updated']} updated, {$result['skipped']} skipped.";

        return redirect()
            ->route('settings.registry-import', ['type' => $validated['type']])
            ->with('success', $msg)
            ->with('registry_import_result', $result);
    }
}
