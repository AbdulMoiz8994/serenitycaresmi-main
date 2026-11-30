<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ClientDocumentsExportService
{
    public function __construct(
        protected DocumentStorageService $documentStorage
    ) {}

    /**
     * @return array<int, array{document: Document, folder: string}>
     */
    public function groupedDocuments(Client $client): array
    {
        return $client->documents
            ->filter(fn (Document $document) => empty($document->archived_at))
            ->sortByDesc('created_at')
            ->map(function (Document $document) {
                return [
                    'document' => $document,
                    'folder' => $this->folderFor($document),
                ];
            })
            ->values()
            ->all();
    }

    /** Folder keys a document can be filed under (matches the Documents tab). */
    public const FOLDERS = ['intake', 'eligibility', 'authorizations', 'compliance', 'forms', 'billing', 'general'];

    /** Human labels for each folder key — the same names shown in the Documents tab picker. */
    public const FOLDER_LABELS = [
        'intake' => 'Intake & Identity',
        'eligibility' => 'Eligibility',
        'authorizations' => 'Authorizations',
        'compliance' => 'Compliance Forms',
        'forms' => 'Forms',
        'billing' => 'Billing — Claims & EOBs',
        'general' => 'General',
    ];

    /**
     * Resolve a folder picker value (label OR key) to a canonical folder key.
     * Lets the Scan/Upload modal's chosen folder become an authoritative override
     * so name-based heuristics can't misfile a document the user placed by hand.
     */
    public static function folderKeyForLabel(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $norm = strtolower(trim($value));
        foreach (self::FOLDER_LABELS as $key => $label) {
            if (strtolower($label) === $norm) {
                return $key;
            }
        }

        return in_array($norm, self::FOLDERS, true) ? $norm : null;
    }

    public function folderFor(Document $document): string
    {
        // An explicit folder override (set via "Move to folder") always wins.
        $override = strtolower((string) ($document->folder ?? ''));
        if ($override !== '' && in_array($override, self::FOLDERS, true)) {
            return $override;
        }

        $category = strtolower((string) ($document->category ?? ''));
        $type = strtolower((string) ($document->type ?? ''));
        $name = strtolower((string) $document->name);

        if (str_contains($category, 'authorization') || str_contains($name, 'pa')) {
            return 'authorizations';
        }

        if (
            str_contains($category, 'compliance')
            || str_contains($name, 'compliance')
            || str_contains($category, 'wellness')
            || str_contains($name, 'wellness call')
        ) {
            return 'compliance';
        }

        // Signed FormSubmission PDFs (non-compliance) and any document typed as form.
        if ($type === 'form' || $category === 'forms') {
            return 'forms';
        }

        if (str_contains($category, 'billing') || str_contains($name, 'claim') || str_contains($name, 'eob')) {
            return 'billing';
        }

        if (str_contains($category, 'eligibility')) {
            return 'eligibility';
        }

        if (str_contains($category, 'intake') || str_contains($name, 'id')) {
            return 'intake';
        }

        return 'general';
    }

    public function downloadAll(Client $client): StreamedResponse
    {
        $documents = $client->documents->filter(function (Document $document) {
            $disk = $document->disk ?: DocumentStorageService::DISK;

            return Storage::disk($disk)->exists($document->path);
        });

        if ($documents->isEmpty()) {
            abort(404, 'No downloadable documents are available for this client.');
        }

        $zipName = 'client-'.$client->id.'-documents-'.now()->format('Y-m-d').'.zip';
        $tempPath = storage_path('app/temp/'.$zipName);

        if (! is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $zip = new ZipArchive;
        $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($documents as $document) {
            $disk = $document->disk ?: DocumentStorageService::DISK;
            $contents = Storage::disk($disk)->get($document->path);
            $filename = $document->original_filename ?: $document->name ?: basename($document->path);
            $zip->addFromString($this->folderFor($document).'/'.$filename, $contents);
        }

        $zip->close();

        return response()->streamDownload(function () use ($tempPath) {
            readfile($tempPath);
            @unlink($tempPath);
        }, $zipName, ['Content-Type' => 'application/zip']);
    }
}
