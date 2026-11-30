<?php

namespace App\Http\Controllers;

use App\Http\Requests\Document\StoreDocumentRequest;
use App\Http\Requests\Document\StoreSignatureRequest;
use App\Models\Document;
use App\Services\DocumentStorageService;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    public function __construct(
        protected DocumentStorageService $documentStorage
    ) {}

    /**
     * Build a standardised, human-readable document name that always carries the
     * subject's name. Base = the provided name, else the document type, else the
     * folder. Appends " — {Subject Name}" when it isn't already present.
     */
    protected function standardDocumentName(?string $provided, ?string $type, ?string $category, $documentable): string
    {
        $base = trim((string) ($provided ?: $type ?: $category ?: 'Document'));

        $subject = '';
        if ($documentable instanceof \App\Models\Client || $documentable instanceof \App\Models\Employee) {
            $subject = trim(($documentable->first_name ?? '').' '.($documentable->last_name ?? ''));
        }

        if ($subject !== '' && stripos($base, $subject) === false) {
            $base = rtrim($base, " -—").' — '.$subject;
        }

        return $base;
    }

    public function store(StoreDocumentRequest $request)
    {
        $documentable = $this->documentStorage->resolveDocumentable(
            $request->input('documentable_type'),
            (int) $request->input('documentable_id')
        );

        $this->documentStorage->assertCanAttachTo(auth()->user(), $documentable);

        $category = $request->filled('category') ? $request->input('category') : 'General';

        // Standardised naming: every saved file carries the subject's name — e.g.
        // "Prior Authorization Letter — Grace Whitfield" — so files are consistently
        // identifiable. Uses the provided name (or the type/folder) as the base and
        // appends the client/caregiver name when it isn't already in the name.
        $displayName = $this->standardDocumentName(
            $request->input('name'),
            $request->input('type'),
            $category,
            $documentable
        );

        $document = $this->documentStorage->storeUploadedFile(
            $request->file('file'),
            $documentable,
            $displayName,
            // Folder chosen in the upload modal (or AI-suggested) — persisted so the
            // document lands in the right folder instead of always "General".
            $category,
            $request->input('type')
        );

        // Pin the chosen folder as an explicit override so the file lands EXACTLY
        // where the user (or the classifier) placed it — the name/type heuristics
        // in folderFor() can't override a hand-picked folder.
        $folderKey = \App\Services\ClientDocumentsExportService::folderKeyForLabel($category);
        if ($folderKey && $document) {
            $document->update(['folder' => $folderKey]);
        }

        // Front ID uploads set the chart avatar (image or PDF). Back-of-ID is filed only.
        if ($document
            && ($documentable instanceof \App\Models\Client || $documentable instanceof \App\Models\Employee)
            && $this->documentStorage->isIdDocument($request->input('type'), $displayName, $document->original_filename)
            && ! preg_match('/\bback\s*id\b/i', $displayName.' '.($document->original_filename ?? ''))) {
            $this->documentStorage->applyProfilePhotoFromDocument($documentable, $document, overwrite: true);
        }

        // Auto-tick the document checklist: filing a document that matches a checklist
        // item (by name / type / folder) checks that item off automatically.
        if ($document && $documentable instanceof \App\Models\Client) {
            $key = \App\Support\DocumentChecklistItems::keyForDocument(
                $displayName,
                $request->input('type'),
                trim(($category ?? '').' '.($folderKey ?? ''))
            );
            // Folder-targeted uploads from the checklist "Upload" button also tick
            // the matching item when the filename alone is ambiguous.
            if (! $key && $folderKey === 'authorizations') {
                $authBlob = strtolower($displayName.' '.($document->original_filename ?? ''));
                $key = (str_contains($authBlob, 'time and task')
                    || str_contains($authBlob, 'time & task')
                    || str_contains($authBlob, 'task sheet'))
                    ? 'time-and-task-sheet'
                    : 'prior-authorization-letter';
            }
            if ($key) {
                $checked = collect($documentable->document_checklist ?? []);
                // Prefer the live Settings key if the slug differs slightly.
                $liveKey = collect(\App\Support\DocumentChecklistItems::list())
                    ->first(fn ($i) => $i['key'] === $key || str_contains($i['key'], str_replace('-letter', '', $key)));
                $tickKey = $liveKey['key'] ?? $key;
                if (! $checked->contains($tickKey)) {
                    $documentable->update([
                        'document_checklist' => $checked->push($tickKey)->unique()->values()->all(),
                    ]);
                }
            }
        }

        // Direct the user to the Documents tab, opened to the folder the file
        // landed in, so "scan & upload → suggested folder" actually takes them there.
        if ($documentable instanceof \App\Models\Client) {
            return redirect()
                ->route('clients.show', array_filter([
                    'id' => $documentable->id,
                    'tab' => 'documents',
                    'folder' => $folderKey,
                ]))
                ->with('success', 'Document uploaded and filed'.($folderKey ? ' in '.($category).'.' : '.'));
        }

        if ($documentable instanceof \App\Models\Employee
            && \Illuminate\Support\Facades\Route::has('caregivers.show')) {
            return redirect()
                ->route('caregivers.show', ['id' => $documentable->id, 'tab' => 'documents'])
                ->with('success', 'Document uploaded successfully and queued for verification.');
        }

        return redirect()->back()->with('success', 'Document uploaded successfully and queued for verification.');
    }

    public function storeSignature(StoreSignatureRequest $request)
    {
        try {
            $documentable = $this->documentStorage->resolveDocumentable(
                $request->input('documentable_type'),
                (int) $request->input('documentable_id')
            );

            $this->documentStorage->assertCanAttachTo(auth()->user(), $documentable);

            $document = $this->documentStorage->storeSignature(
                $request->input('signature'),
                $documentable,
                $request->input('document_name')
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Digital signature saved and attached to record.',
            'document' => $document,
        ]);
    }

    public function verify($id)
    {
        $doc = Document::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('verify', $doc);
        $doc->update(['verification_status' => 'Verified']);

        return redirect()->back()->with('success', 'Document verified successfully.');
    }

    /**
     * Approve several pending documents at once (Compliance → Documents
     * review queue). Each document is authorized individually; any the user
     * can't verify are skipped.
     */
    public function verifyBulk(\Illuminate\Http\Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer'],
        ]);

        $done = 0;
        $skipped = 0;
        foreach (Document::withoutGlobalScopes()->whereIn('id', $data['ids'])->get() as $doc) {
            if (! $request->user()?->can('verify', $doc)) {
                $skipped++;
                continue;
            }
            if ($doc->verification_status !== 'Verified') {
                $doc->update(['verification_status' => 'Verified']);
                $done++;
            }
        }

        $msg = $done.' document'.($done === 1 ? '' : 's').' approved.'.($skipped ? ' '.$skipped.' skipped (no permission).' : '');

        return redirect()->back()->with($done ? 'success' : 'warning', $msg);
    }

    public function download($id)
    {
        $document = Document::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('download', $document);

        return $this->documentStorage->downloadResponse($document);
    }

    /**
     * Re-file a document into a different folder when the auto-classification
     * put it in the wrong place. Sets the explicit folder override that
     * ClientDocumentsExportService::folderFor() honours.
     */
    public function move($id, \Illuminate\Http\Request $request)
    {
        $document = Document::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('verify', $document);

        $validated = $request->validate([
            'folder' => ['required', 'string', 'in:'.implode(',', \App\Services\ClientDocumentsExportService::FOLDERS)],
        ]);

        $document->update(['folder' => $validated['folder']]);

        return redirect()->back()->with('success', 'Document moved to '.ucfirst($validated['folder']).'.');
    }

    /**
     * Archive a document — hides it from the active list without destroying the
     * file. Reversible via restore(); the underlying record and file are kept so
     * nothing is permanently lost.
     */
    public function archive($id)
    {
        $document = Document::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('verify', $document);

        $document->update(['archived_at' => now()]);

        return redirect()->back()->with('success', 'Document archived. You can restore it from the Archived section.');
    }

    /** Restore a previously archived document back into the active list. */
    public function restore($id)
    {
        $document = Document::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('verify', $document);

        $document->update(['archived_at' => null]);

        return redirect()->back()->with('success', 'Document restored.');
    }
}
