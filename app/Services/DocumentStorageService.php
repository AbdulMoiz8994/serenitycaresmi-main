<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Intake;
use App\Models\User;
use App\Support\CaregiverStatus;
use App\Support\ClientRegistryStatus;
use App\Support\HeicJpegConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentStorageService
{
    public const DISK = 'local';

    public const MAX_SIGNATURE_BYTES = 512000;

    /**
     * @var array<string, class-string<Model>>
     */
    protected array $documentableTypes = [
        'Client' => Client::class,
        'Employee' => Employee::class,
        'Intake' => Intake::class,
    ];

    public function resolveDocumentable(string $type, int $id): Model
    {
        $class = $this->documentableTypes[$type] ?? null;

        if (! $class) {
            throw ValidationException::withMessages([
                'documentable_type' => 'Invalid document subject type.',
            ]);
        }

        return $class::withoutGlobalScopes()->findOrFail($id);
    }

    public function assertCanAttachTo(User $user, Model $documentable): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $userOrgId = $user->organization_id;
        $documentableOrgId = $documentable->organization_id ?? null;

        if (! $userOrgId || ! $documentableOrgId || (int) $userOrgId !== (int) $documentableOrgId) {
            abort(403, 'You cannot upload documents to records outside your organization.');
        }
    }

    public function storeUploadedFile(
        UploadedFile $file,
        Model $documentable,
        string $displayName,
        ?string $category = 'General',
        ?string $type = null
    ): Document {
        $originalFilename = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $storedFilename = Str::uuid().'.'.$extension;
        $directory = 'documents/'.$this->morphStorageSegment($documentable).'/'.$documentable->getKey();
        $path = $file->storeAs($directory, $storedFilename, self::DISK);

        return Document::create([
            'organization_id' => $documentable->organization_id,
            'name' => $displayName,
            'documentable_id' => $documentable->getKey(),
            'documentable_type' => $documentable->getMorphClass(),
            'path' => $this->normalizeStoragePath((string) $path),
            'disk' => self::DISK,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'original_filename' => $originalFilename,
            'type' => $type,
            'category' => $category ?? 'General',
            'verification_status' => 'Pending',
            'uploaded_by' => auth()->id(),
        ]);
    }

    /**
     * Copy a local filesystem file (e.g. Google Drive for Desktop path) onto the
     * private chart disk. Used by the one-time document migration tool.
     */
    public function storeFromPath(
        string $absolutePath,
        Model $documentable,
        string $originalFilename,
        ?string $category = 'General',
        ?string $type = null,
        ?string $folder = null,
        ?int $uploadedBy = null
    ): Document {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw ValidationException::withMessages([
                'file' => 'Source file is missing or unreadable.',
            ]);
        }

        $maxBytes = ((int) config('document_migration.max_kilobytes', config('uploads.max_kilobytes', 10240))) * 1024;
        $size = filesize($absolutePath) ?: 0;
        if ($size <= 0 || ($maxBytes > 0 && $size > $maxBytes)) {
            throw ValidationException::withMessages([
                'file' => 'File is empty or exceeds the configured size limit.',
            ]);
        }

        $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION) ?: pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'bin');
        $allowed = array_map('strtolower', config('document_migration.allowed_extensions', []));
        if ($allowed !== [] && ! in_array($extension, $allowed, true)) {
            throw ValidationException::withMessages([
                'file' => 'File type is not allowed for migration.',
            ]);
        }

        $mime = @mime_content_type($absolutePath) ?: 'application/octet-stream';
        $displayName = preg_replace('/[\\\\\\/:*?"<>|]+/', '-', pathinfo($originalFilename, PATHINFO_FILENAME)) ?: 'Document';
        $displayName = Str::limit(trim($displayName), 180, '');
        $storedFilename = Str::uuid().'.'.$extension;
        $directory = 'documents/'.$this->morphStorageSegment($documentable).'/'.$documentable->getKey();
        $path = $directory.'/'.$storedFilename;

        Storage::disk(self::DISK)->put($path, file_get_contents($absolutePath));

        return Document::create([
            'organization_id' => $documentable->organization_id,
            'name' => $displayName,
            'documentable_id' => $documentable->getKey(),
            'documentable_type' => $documentable->getMorphClass(),
            'path' => $path,
            'disk' => self::DISK,
            'mime_type' => $mime,
            'file_size' => $size,
            'original_filename' => basename($originalFilename),
            'type' => $type,
            'category' => $category ?? 'General',
            'folder' => $folder,
            'verification_status' => 'Pending',
            'uploaded_by' => $uploadedBy ?? auth()->id(),
        ]);
    }

    /**
     * Client registry tabs (same keys/labels as Clients index).
     * Values are filter keys; "Approved" maps to Active charts.
     *
     * @var array<string, string>
     */
    public const ID_PHOTO_CLIENT_TABS = [
        'pending' => 'Pending',
        'active' => 'Approved',
        'on_hold' => 'On Hold',
        'denied' => 'Denied',
        'discharged' => 'Discharged',
        'deceased' => 'Deceased',
        'all' => 'All',
    ];

    /**
     * Caregiver registry tabs (same keys/labels as Caregivers index).
     * Key "Pending" is shown as Onboarding.
     *
     * @var array<string, string>
     */
    public const ID_PHOTO_CAREGIVER_TABS = [
        'Pending' => 'Onboarding',
        'Active' => 'Active',
        'On Leave' => 'On leave',
        'On Hold' => 'On hold',
        'Inactive' => 'Inactive',
        'all' => 'All',
    ];

    /** Default catch-up: Pending + Approved (clients), Onboarding + Active (caregivers). */
    public const ID_PHOTO_DEFAULT_CLIENT_TABS = ['pending', 'active'];

    public const ID_PHOTO_DEFAULT_CAREGIVER_TABS = ['Pending', 'Active'];

    /**
     * True when a document looks like a photo ID (scan / checklist ID item).
     */
    public function isIdDocument(?string $type, ?string $name, ?string $originalFilename = null): bool
    {
        if (strcasecmp(trim((string) $type), 'ID') === 0) {
            return true;
        }

        $hay = $this->idDocumentHaystack($type, $name, $originalFilename);

        if ($hay === '') {
            return false;
        }

        // Require a word boundary before "id … medica" so surnames like "Obeid Medical…" do not match.
        return (bool) preg_match(
            '/\b(photo\s*id|state\s*id|driver.?s?\s*licen[cs]e|identification|front\s*id|back\s*id|client\s*id|caregiver\s*id)\b|\bid\b|\bid\s*[\/_-]?\s*medica/',
            $hay
        );
    }

    /** True when the label clearly means the back of an ID (never use for avatar). */
    public function isBackIdDocument(?string $type, ?string $name, ?string $originalFilename = null): bool
    {
        $hay = $this->idDocumentHaystack($type, $name, $originalFilename);

        return $hay !== '' && (bool) preg_match('/\bback\s*id\b/', $hay);
    }

    /** SSN / social cards are typed as ID in some imports — never use for avatar. */
    public function isSocialOrSsnDocument(?string $type, ?string $name, ?string $originalFilename = null): bool
    {
        $hay = $this->idDocumentHaystack($type, $name, $originalFilename);

        return $hay !== '' && (bool) preg_match(
            '/\b(social\s*security|social\s*card|\bssn\b|ss\s*card)\b/',
            $hay
        );
    }

    /** Front-of-ID only — suitable for chart avatar derivation. */
    public function isFrontIdDocument(?string $type, ?string $name, ?string $originalFilename = null): bool
    {
        return $this->isIdDocument($type, $name, $originalFilename)
            && ! $this->isBackIdDocument($type, $name, $originalFilename)
            && ! $this->isSocialOrSsnDocument($type, $name, $originalFilename);
    }

    protected function idDocumentHaystack(?string $type, ?string $name, ?string $originalFilename = null): string
    {
        $hay = ' '.strtolower(trim(implode(' ', array_filter([
            (string) $type,
            (string) $name,
            (string) $originalFilename,
        ])))).' ';

        return trim($hay) === '' ? '' : $hay;
    }

    /**
     * Store a scanned ID: files it in Intake & Identity and optionally derives
     * a profile photo (front of ID only — pass $asProfilePhoto false for the back).
     * Returns [Document, ?string $photoPath].
     */
    public function storeIdScan(UploadedFile $file, Model $documentable, string $displayName, bool $asProfilePhoto = true, ?string $auditSource = 'auto_scan'): array
    {
        $document = $this->storeUploadedFile($file, $documentable, $displayName, 'Intake & Identity', 'ID');

        $photoPath = null;
        if ($asProfilePhoto) {
            $photoPath = $this->applyProfilePhoto($documentable, $file->getRealPath(), overwrite: true);
            if ($auditSource && ($documentable instanceof Client || $documentable instanceof Employee)) {
                try {
                    \App\Models\IdPhotoAgentRun::recordSingleAuto(
                        $documentable,
                        $auditSource,
                        $document,
                        $photoPath,
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return [$document, $photoPath];
    }

    /**
     * Derive a cropped avatar from a local file and optionally write photo_path.
     * Returns the relative storage path, or null when no usable image can be made.
     */
    public function applyProfilePhoto(Model $documentable, string $absolutePath, bool $overwrite = true): ?string
    {
        // Broken photo_path (DB set but file missing / backslash morph paths) must not block a refill.
        if (! $overwrite && $this->hasUsableProfilePhoto($documentable)) {
            return null;
        }

        $photoPath = $this->deriveProfilePhotoFromPath($documentable, $absolutePath);
        if ($photoPath === null) {
            return null;
        }

        if ($documentable instanceof Client || $documentable instanceof Employee) {
            $documentable->update(['photo_path' => $photoPath]);
        }

        return $photoPath;
    }

    /**
     * Derive + set photo from an already-stored Document row (pick-from-docs / backfill).
     */
    public function applyProfilePhotoFromDocument(Model $documentable, Document $document, bool $overwrite = true): ?string
    {
        $absolute = $this->documentAbsolutePath($document);
        if ($absolute === null) {
            return null;
        }

        return $this->applyProfilePhoto($documentable, $absolute, $overwrite);
    }

    /** True when the stored document bytes are present on disk. */
    public function documentFileExists(Document $document): bool
    {
        return $this->documentAbsolutePath($document) !== null;
    }

    public function documentAbsolutePath(Document $document): ?string
    {
        $disk = $this->resolveDisk($document);
        $path = $this->normalizeStoragePath((string) $document->path);
        if ($path === '' || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $absolute = Storage::disk($disk)->path($path);

        return (is_file($absolute) && is_readable($absolute) && filesize($absolute) > 0)
            ? $absolute
            : null;
    }

    public function hasUsableProfilePhoto(Model $documentable): bool
    {
        $path = $this->normalizeStoragePath((string) ($documentable->photo_path ?? ''));
        if ($path === '') {
            return false;
        }

        return Storage::disk(self::DISK)->exists($path);
    }

    /** Morph class as a safe storage folder segment (never backslashes). */
    public function morphStorageSegment(Model $documentable): string
    {
        return str_replace('\\', '/', $documentable->getMorphClass());
    }

    public function normalizeStoragePath(string $path): string
    {
        return str_replace('\\', '/', trim($path));
    }

    /**
     * @param  list<string>|null  $tabs
     * @param  list<string>|null  $legacyStatuses
     * @return list<string>
     */
    protected function normalizeClientTabs(?array $tabs, bool $allStatuses, ?array $legacyStatuses): array
    {
        if ($allStatuses) {
            return ['all'];
        }
        if (is_array($tabs) && $tabs !== []) {
            $tabs = array_values(array_intersect(array_keys(self::ID_PHOTO_CLIENT_TABS), $tabs));

            return $tabs !== [] ? $tabs : self::ID_PHOTO_DEFAULT_CLIENT_TABS;
        }
        // Legacy --status=* names → best-effort tab keys
        if (is_array($legacyStatuses) && $legacyStatuses !== []) {
            $mapped = [];
            foreach ($legacyStatuses as $name) {
                $key = ClientRegistryStatus::normalize($name);
                if (isset(self::ID_PHOTO_CLIENT_TABS[$key])) {
                    $mapped[] = $key;
                }
            }

            return $mapped !== [] ? array_values(array_unique($mapped)) : self::ID_PHOTO_DEFAULT_CLIENT_TABS;
        }

        return self::ID_PHOTO_DEFAULT_CLIENT_TABS;
    }

    /**
     * @param  list<string>|null  $tabs
     * @param  list<string>|null  $legacyStatuses
     * @return list<string>
     */
    protected function normalizeCaregiverTabs(?array $tabs, bool $allStatuses, ?array $legacyStatuses): array
    {
        if ($allStatuses) {
            return ['all'];
        }
        if (is_array($tabs) && $tabs !== []) {
            $tabs = array_values(array_intersect(array_keys(self::ID_PHOTO_CAREGIVER_TABS), $tabs));

            return $tabs !== [] ? $tabs : self::ID_PHOTO_DEFAULT_CAREGIVER_TABS;
        }
        if (is_array($legacyStatuses) && $legacyStatuses !== []) {
            $mapped = [];
            foreach ($legacyStatuses as $name) {
                if (isset(self::ID_PHOTO_CAREGIVER_TABS[$name])) {
                    $mapped[] = $name;
                } elseif (str_contains(strtolower($name), 'onboard') || str_contains(strtolower($name), 'pending')) {
                    $mapped[] = 'Pending';
                }
            }

            return $mapped !== [] ? array_values(array_unique($mapped)) : self::ID_PHOTO_DEFAULT_CAREGIVER_TABS;
        }

        return self::ID_PHOTO_DEFAULT_CAREGIVER_TABS;
    }

    /** @param  list<string>  $tabs */
    protected function applyClientTabFilter(Builder $query, array $tabs): void
    {
        if (in_array('all', $tabs, true)) {
            return;
        }

        $query->where(function (Builder $outer) use ($tabs) {
            foreach ($tabs as $tab) {
                $outer->orWhere(function (Builder $q) use ($tab) {
                    match ($tab) {
                        'pending' => $q->where(function (Builder $w) {
                            $w->whereIn('status', Client::WAITING_STATUSES)
                                ->orWhere('status', 'like', '%Pending%')
                                ->orWhereNull('status')
                                ->orWhere('status', '')
                                ->orWhereHas('statusRecord', function (Builder $s) {
                                    $s->whereIn('name', Client::WAITING_STATUSES)
                                        ->orWhere('name', 'like', '%Pending%');
                                });
                        }),
                        'active' => $q->where(function (Builder $w) {
                            $w->where('status', 'Active')
                                ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'Active'));
                        }),
                        'on_hold' => $q->where(function (Builder $w) {
                            $w->where('status', 'like', '%Hold%')
                                ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'like', '%Hold%'));
                        }),
                        'denied' => $q->where(function (Builder $w) {
                            $w->where('status', 'Denied')
                                ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'Denied'));
                        }),
                        'discharged' => $q->where(function (Builder $w) {
                            $w->where('status', 'Discharged')
                                ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'Discharged'));
                        }),
                        'deceased' => $q->where(function (Builder $w) {
                            $w->where('status', 'Deceased')
                                ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'Deceased'));
                        }),
                        default => $q->whereRaw('1 = 0'),
                    };
                });
            }
        });
    }

    /** @param  list<string>  $tabs */
    protected function applyCaregiverTabFilter(Builder $query, array $tabs): void
    {
        if (in_array('all', $tabs, true)) {
            return;
        }

        // Broad SQL prefilter; caregiverMatchesTabs applies CaregiverStatus::normalize.
        $query->where(function (Builder $outer) use ($tabs) {
            foreach ($tabs as $tab) {
                $outer->orWhere(function (Builder $q) use ($tab) {
                    match ($tab) {
                        'Pending' => $q->where('onboarding_status', 'Pending onboarding')
                            ->orWhere('status', 'like', '%Pending%'),
                        'Active' => $q->where(function (Builder $w) {
                            $w->where('status', 'Active')
                                ->orWhereNull('status')
                                ->orWhere('status', '');
                        }),
                        'On Hold' => $q->where('status', 'On Hold'),
                        'On Leave' => $q->where('status', 'On Leave'),
                        'Inactive' => $q->whereIn('status', ['Inactive', 'Terminated', 'Discharged']),
                        default => $q->whereRaw('1 = 0'),
                    };
                });
            }
        });
    }

    /** @param  list<string>  $tabs */
    protected function clientMatchesTabs(Client $client, array $tabs): bool
    {
        if (in_array('all', $tabs, true)) {
            return true;
        }
        $key = ClientRegistryStatus::normalize($client->statusRecord?->name ?? $client->status ?? '');

        return in_array($key, $tabs, true);
    }

    /** @param  list<string>  $tabs */
    protected function caregiverMatchesTabs(Employee $caregiver, array $tabs): bool
    {
        if (in_array('all', $tabs, true)) {
            return true;
        }

        return in_array(CaregiverStatus::normalize($caregiver), $tabs, true);
    }

    /**
     * Fill photo_path for clients/caregivers who have a front ID on file but no avatar yet.
     *
     * @param  array{
     *     org_id?: int|null,
     *     dry_run?: bool,
     *     all_statuses?: bool,
     *     clients_only?: bool,
     *     caregivers_only?: bool,
     *     client_tabs?: list<string>|null,
     *     caregiver_tabs?: list<string>|null,
     *     statuses?: list<string>|null
     * }  $options
     * @return array{
     *   candidates:int, with_id:int, updated:int, no_image:int, file_missing:int, skipped_back_only:int, no_id:int,
     *   dry_run:bool, items:list<array<string,mixed>>
     * }
     */
    public function backfillMissingProfilePhotos(?int $orgId = null, bool $dryRun = false, array $options = []): array
    {
        $orgId = array_key_exists('org_id', $options) ? $options['org_id'] : $orgId;
        $dryRun = array_key_exists('dry_run', $options) ? (bool) $options['dry_run'] : $dryRun;
        $allStatuses = (bool) ($options['all_statuses'] ?? false);
        $clientsOnly = (bool) ($options['clients_only'] ?? false);
        $caregiversOnly = (bool) ($options['caregivers_only'] ?? false);
        $collectItems = (bool) ($options['collect_items'] ?? true);
        $maxNoIdItems = (int) ($options['max_no_id_items'] ?? 100);

        $clientTabs = $this->normalizeClientTabs($options['client_tabs'] ?? null, $allStatuses, $options['statuses'] ?? null);
        $caregiverTabs = $this->normalizeCaregiverTabs($options['caregiver_tabs'] ?? null, $allStatuses, $options['statuses'] ?? null);

        $classes = [];
        if (! $caregiversOnly) {
            $classes[] = Client::class;
        }
        if (! $clientsOnly) {
            $classes[] = Employee::class;
        }

        $candidates = 0;
        $withId = 0;
        $updated = 0;
        $noImage = 0;
        $fileMissing = 0;
        $skippedBackOnly = 0;
        $noId = 0;
        $noIdItemsLogged = 0;
        /** @var list<array<string, mixed>> $items */
        $items = [];

        foreach ($classes as $class) {
            $query = $class::withoutGlobalScopes()
                ->where(function ($q) {
                    $q->whereNull('photo_path')->orWhere('photo_path', '');
                })
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->orderBy('id');

            if ($class === Client::class) {
                $this->applyClientTabFilter($query, $clientTabs);
            } else {
                $this->applyCaregiverTabFilter($query, $caregiverTabs);
            }

            foreach ($query->cursor() as $person) {
                // Caregiver tabs use CaregiverStatus::normalize (onboarding-aware) — refine in PHP.
                if ($class === Employee::class && ! $this->caregiverMatchesTabs($person, $caregiverTabs)) {
                    continue;
                }
                if ($class === Client::class && ! $this->clientMatchesTabs($person, $clientTabs)) {
                    continue;
                }

                $candidates++;
                $subjectType = $class === Client::class ? 'Client' : 'Employee';
                $subjectName = trim(($person->first_name ?? '').' '.($person->last_name ?? '')) ?: '#'.$person->getKey();
                $subjectStatus = $class === Employee::class
                    ? CaregiverStatus::normalize($person)
                    : (string) ($person->statusRecord?->name ?? $person->status ?? '');

                $docs = $person->documents()
                    ->whereNull('archived_at')
                    ->orderByDesc('id')
                    ->get(['id', 'name', 'type', 'original_filename', 'path', 'disk', 'mime_type']);

                $frontId = $docs->first(fn (Document $d) => $this->isFrontIdDocument($d->type, $d->name, $d->original_filename));
                if (! $frontId) {
                    $anyId = $docs->first(fn (Document $d) => $this->isIdDocument($d->type, $d->name, $d->original_filename));
                    if ($anyId) {
                        $skippedBackOnly++;
                        if ($collectItems) {
                            $items[] = [
                                'subject_type' => $subjectType,
                                'subject_id' => (int) $person->getKey(),
                                'subject_name' => $subjectName,
                                'subject_status' => $subjectStatus,
                                'outcome' => 'back_id_only',
                                'document_id' => (int) $anyId->id,
                                'document_name' => (string) $anyId->name,
                                'photo_path' => null,
                                'detail' => 'Only back-of-ID documents found; avatar not set.',
                            ];
                        }
                    } else {
                        $noId++;
                        if ($collectItems && $noIdItemsLogged < $maxNoIdItems) {
                            $noIdItemsLogged++;
                            $items[] = [
                                'subject_type' => $subjectType,
                                'subject_id' => (int) $person->getKey(),
                                'subject_name' => $subjectName,
                                'subject_status' => $subjectStatus,
                                'outcome' => 'no_id',
                                'document_id' => null,
                                'document_name' => null,
                                'photo_path' => null,
                                'detail' => 'No ID document on chart.',
                            ];
                        }
                    }

                    continue;
                }
                $withId++;

                if (! $this->documentFileExists($frontId)) {
                    $fileMissing++;
                    if ($collectItems) {
                        $items[] = [
                            'subject_type' => $subjectType,
                            'subject_id' => (int) $person->getKey(),
                            'subject_name' => $subjectName,
                            'subject_status' => $subjectStatus,
                            'outcome' => 'file_missing',
                            'document_id' => (int) $frontId->id,
                            'document_name' => (string) $frontId->name,
                            'photo_path' => null,
                            'detail' => 'ID document is listed on the chart, but the file is missing from storage (re-import / Sync from Drive).',
                        ];
                    }

                    continue;
                }

                if ($dryRun) {
                    $updated++;
                    if ($collectItems) {
                        $items[] = [
                            'subject_type' => $subjectType,
                            'subject_id' => (int) $person->getKey(),
                            'subject_name' => $subjectName,
                            'subject_status' => $subjectStatus,
                            'outcome' => 'would_update',
                            'document_id' => (int) $frontId->id,
                            'document_name' => (string) $frontId->name,
                            'photo_path' => null,
                            'detail' => 'Dry run — would crop avatar from front ID.',
                        ];
                    }

                    continue;
                }

                $path = $this->applyProfilePhotoFromDocument($person, $frontId, overwrite: false);
                if ($path !== null) {
                    $updated++;
                    if ($collectItems) {
                        $items[] = [
                            'subject_type' => $subjectType,
                            'subject_id' => (int) $person->getKey(),
                            'subject_name' => $subjectName,
                            'subject_status' => $subjectStatus,
                            'outcome' => 'updated',
                            'document_id' => (int) $frontId->id,
                            'document_name' => (string) $frontId->name,
                            'photo_path' => $path,
                            'detail' => 'Profile photo set from front ID.',
                        ];
                    }
                } else {
                    $noImage++;
                    if ($collectItems) {
                        $items[] = [
                            'subject_type' => $subjectType,
                            'subject_id' => (int) $person->getKey(),
                            'subject_name' => $subjectName,
                            'subject_status' => $subjectStatus,
                            'outcome' => 'no_image',
                            'document_id' => (int) $frontId->id,
                            'document_name' => (string) $frontId->name,
                            'photo_path' => null,
                            'detail' => 'Front ID file is on disk but could not be rasterized/cropped (HEIC needs Imagick; scanned PDF needs Ghostscript or mutool).',
                        ];
                    }
                }
            }
        }

        return [
            'candidates' => $candidates,
            'with_id' => $withId,
            'updated' => $updated,
            'no_image' => $noImage,
            'file_missing' => $fileMissing,
            'skipped_back_only' => $skippedBackOnly,
            'no_id' => $noId,
            'dry_run' => $dryRun,
            'items' => $items,
        ];
    }

    /**
     * Build an avatar file under avatars/{morph}/{id}.jpg from an image or PDF path.
     * Does not touch the model — callers use applyProfilePhoto for that.
     */
    public function deriveProfilePhotoFromPath(Model $documentable, string $absolutePath): ?string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        $jpeg = $this->rasterizeIdSource($absolutePath);
        if ($jpeg === null) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'idphoto_');
        if ($tmp === false) {
            return null;
        }
        $tmpJpg = $tmp.'.jpg';
        @unlink($tmp);
        if (@file_put_contents($tmpJpg, $jpeg) === false) {
            @unlink($tmpJpg);

            return null;
        }

        try {
            $cropped = $this->cropIdHeadshot($tmpJpg);
            $bytes = $cropped ?? $jpeg;
            $base = 'avatars/'.$this->morphStorageSegment($documentable).'/'.$documentable->getKey();
            $photoPath = $base.'.jpg';
            Storage::disk(self::DISK)->put($photoPath, $bytes);

            return $photoPath;
        } finally {
            @unlink($tmpJpg);
        }
    }

    /**
     * Turn an ID file into JPEG bytes: image as-is, PDF via embedded images or Ghostscript.
     */
    protected function rasterizeIdSource(string $absolutePath): ?string
    {
        $mime = @mime_content_type($absolutePath) ?: '';
        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        // Phone IDs on Drive are often extensionless HEIC — GD cannot decode them.
        if (HeicJpegConverter::isHeic($absolutePath, $mime, $ext)) {
            return HeicJpegConverter::toJpeg($absolutePath);
        }

        if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $data = @file_get_contents($absolutePath);
            if (! is_string($data) || $data === '') {
                return null;
            }
            // Normalize to JPEG via GD when possible so crop + storage stay consistent.
            if (function_exists('imagecreatefromstring')) {
                $img = @imagecreatefromstring($data);
                if ($img !== false) {
                    $img = $this->applyExifOrientation($img, $absolutePath);
                    ob_start();
                    imagejpeg($img, null, 90);
                    $jpeg = ob_get_clean();
                    imagedestroy($img);
                    if (is_string($jpeg) && $jpeg !== '') {
                        return $jpeg;
                    }
                }
            }

            return str_starts_with($data, "\xFF\xD8\xFF") ? $data : null;
        }

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            $fromEmbed = $this->bestEmbeddedPdfJpeg($absolutePath);
            if ($fromEmbed !== null) {
                return $fromEmbed;
            }

            return $this->renderPdfFirstPageJpeg($absolutePath);
        }

        return null;
    }

    /**
     * Prefer the largest landscape-ish embedded JPEG from a scanned ID PDF.
     */
    protected function bestEmbeddedPdfJpeg(string $absolutePath): ?string
    {
        try {
            $images = app(\App\Services\DocumentMigration\DriveDocumentFieldExtractor::class)
                ->extractPdfEmbeddedImages($absolutePath);
        } catch (\Throwable) {
            return null;
        }

        if ($images === []) {
            return null;
        }

        $best = null;
        $bestScore = -1;
        foreach ($images as $jpeg) {
            if (! function_exists('imagecreatefromstring')) {
                $score = strlen($jpeg);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $jpeg;
                }

                continue;
            }
            $img = @imagecreatefromstring($jpeg);
            if ($img === false) {
                continue;
            }
            $w = imagesx($img);
            $h = imagesy($img);
            imagedestroy($img);
            // Prefer larger images; slight bonus for landscape (typical ID card scan).
            $score = ($w * $h) + ($w >= $h ? (int) ($w * $h * 0.1) : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $jpeg;
            }
        }

        return $best;
    }

    /**
     * Render PDF page 1 to JPEG via Ghostscript or mutool when available.
     */
    protected function renderPdfFirstPageJpeg(string $absolutePath): ?string
    {
        $fromGs = $this->ghostscriptFirstPageJpeg($absolutePath);
        if ($fromGs !== null) {
            return $fromGs;
        }

        return $this->mutoolFirstPageJpeg($absolutePath);
    }

    /**
     * Render PDF page 1 to JPEG via Ghostscript when available.
     */
    protected function ghostscriptFirstPageJpeg(string $absolutePath): ?string
    {
        $gs = $this->resolveBinary([
            'gs',
            'gswin64c',
            'gswin32c',
            'C:\\Program Files\\gs\\gs10.04.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.03.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.02.1\\bin\\gswin64c.exe',
        ]);
        if ($gs === null) {
            return null;
        }

        $out = tempnam(sys_get_temp_dir(), 'gsid_');
        if ($out === false) {
            return null;
        }
        $outJpg = $out.'.jpg';
        @unlink($out);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $cmd = escapeshellarg($gs)
            .' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=jpeg -dJPEGQ=90 -r150'
            .' -dFirstPage=1 -dLastPage=1 -sOutputFile='.escapeshellarg($outJpg).' '
            .escapeshellarg($absolutePath).' 2>'.$null;
        @shell_exec($cmd);

        $bytes = is_file($outJpg) ? @file_get_contents($outJpg) : false;
        @unlink($outJpg);

        return is_string($bytes) && str_starts_with($bytes, "\xFF\xD8\xFF") ? $bytes : null;
    }

    /**
     * Render PDF page 1 via MuPDF mutool (PNG → JPEG). mutool has no jpeg device;
     * Ghostscript remains preferred when present.
     */
    protected function mutoolFirstPageJpeg(string $absolutePath): ?string
    {
        if (! function_exists('imagecreatefrompng') && ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $mutool = $this->resolveBinary(array_values(array_filter([
            'mutool',
            'C:\\Program Files\\Artifex Software\\mupdf\\mutool.exe',
            'C:\\laragon\\bin\\mutool\\mutool.exe',
            getenv('LOCALAPPDATA')
                ? rtrim(str_replace('/', '\\', (string) getenv('LOCALAPPDATA')), '\\')
                    .'\\Microsoft\\WinGet\\Packages\\ArtifexSoftware.mutool_Microsoft.Winget.Source_8wekyb3d8bbwe\\mupdf-1.23.0-windows\\mutool.exe'
                : null,
        ])));
        if ($mutool === null) {
            return null;
        }

        $out = tempnam(sys_get_temp_dir(), 'mtid_');
        if ($out === false) {
            return null;
        }
        $outPng = $out.'.png';
        @unlink($out);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        // mutool draw -o out.png -F png -r 150 input.pdf 1
        $cmd = escapeshellarg($mutool)
            .' draw -q -o '.escapeshellarg($outPng)
            .' -F png -r 150 '
            .escapeshellarg($absolutePath)
            .' 1 2>'.$null;
        @shell_exec($cmd);

        if (! is_file($outPng) || filesize($outPng) < 32) {
            @unlink($outPng);

            return null;
        }

        try {
            $img = @imagecreatefrompng($outPng);
            if ($img === false && function_exists('imagecreatefromstring')) {
                $raw = @file_get_contents($outPng);
                $img = is_string($raw) ? @imagecreatefromstring($raw) : false;
            }
            if ($img === false) {
                return null;
            }
            // Flatten alpha onto white for JPEG.
            $w = imagesx($img);
            $h = imagesy($img);
            $flat = imagecreatetruecolor($w, $h);
            if ($flat === false) {
                imagedestroy($img);

                return null;
            }
            $white = imagecolorallocate($flat, 255, 255, 255);
            imagefilledrectangle($flat, 0, 0, $w, $h, $white);
            imagecopy($flat, $img, 0, 0, 0, 0, $w, $h);
            imagedestroy($img);
            ob_start();
            imagejpeg($flat, null, 90);
            $jpeg = ob_get_clean();
            imagedestroy($flat);

            return is_string($jpeg) && str_starts_with($jpeg, "\xFF\xD8\xFF") ? $jpeg : null;
        } finally {
            @unlink($outPng);
        }
    }

    /**
     * @param  list<string>  $candidates
     */
    protected function resolveBinary(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }
            if ((str_contains($candidate, '\\') || str_contains($candidate, '/')) && is_file($candidate)) {
                return $candidate;
            }
            if (PHP_OS_FAMILY === 'Windows') {
                $where = trim((string) @shell_exec('where.exe '.escapeshellarg($candidate).' 2>NUL'));
                if ($where !== '') {
                    return explode("\n", str_replace("\r", '', $where))[0];
                }
            } else {
                $which = trim((string) @shell_exec('command -v '.escapeshellarg($candidate).' 2>/dev/null'));
                if ($which !== '') {
                    return $which;
                }
            }
        }

        return null;
    }

    /**
     * Best-effort crop of the primary portrait on a US state ID / licence.
     * Matches the left photo panel (≈ red-box region on a Michigan ID): not the
     * ghost image, signature, or demographics text. Returns JPEG binary, or null
     * when GD is missing / the image can't be processed / the card isn't
     * landscape (caller keeps the full image instead).
     */
    private function cropIdHeadshot(string $absolutePath): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! is_file($absolutePath)) {
            return null;
        }

        $data = @file_get_contents($absolutePath);
        if ($data === false) {
            return null;
        }

        $img = @imagecreatefromstring($data);
        if ($img === false) {
            return null;
        }

        // Phone photos of an ID are often rotated via EXIF — respect it first.
        $img = $this->applyExifOrientation($img, $absolutePath);

        $w = imagesx($img);
        $h = imagesy($img);

        // Only auto-crop a clearly-landscape card; portrait/near-square images
        // have an unreliable photo position, so keep the whole image.
        if ($w < 40 || $h < 40 || $w < $h * 1.15) {
            imagedestroy($img);

            return null;
        }

        // Portrait panel on a standard CR80 landscape ID (MI / most US states):
        // left ~27% × mid ~54% — stops above the signature strip.
        $rect = [
            'x' => (int) round($w * 0.035),
            'y' => (int) round($h * 0.18),
            'width' => (int) round($w * 0.275),
            'height' => (int) round($h * 0.54),
        ];

        $crop = @imagecrop($img, $rect);
        imagedestroy($img);
        if ($crop === false) {
            return null;
        }

        ob_start();
        imagejpeg($crop, null, 90);
        $binary = ob_get_clean();
        imagedestroy($crop);

        return $binary ?: null;
    }

    /** Rotate a GD image to match its EXIF orientation (JPEG phone captures). */
    private function applyExifOrientation($img, string $absolutePath)
    {
        if (! function_exists('exif_read_data') || ! function_exists('imagerotate')) {
            return $img;
        }

        $exif = @exif_read_data($absolutePath);
        $rotate = match ((int) ($exif['Orientation'] ?? 0)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($rotate !== 0) {
            $rotated = @imagerotate($img, $rotate, 0);
            if ($rotated !== false) {
                imagedestroy($img);

                return $rotated;
            }
        }

        return $img;
    }

    public function storeSignature(
        string $signatureData,
        Model $documentable,
        string $documentName
    ): Document {
        $binary = $this->decodeSignaturePayload($signatureData);
        $directory = 'signatures/'.$this->morphStorageSegment($documentable).'/'.$documentable->getKey();
        $filename = 'signature_'.time().'_'.Str::random(8).'.png';
        $path = $directory.'/'.$filename;

        Storage::disk(self::DISK)->put($path, $binary);

        return Document::create([
            'organization_id' => $documentable->organization_id,
            'name' => $documentName,
            'documentable_id' => $documentable->getKey(),
            'documentable_type' => $documentable->getMorphClass(),
            'path' => $path,
            'disk' => self::DISK,
            'mime_type' => 'image/png',
            'file_size' => strlen($binary),
            'original_filename' => $filename,
            'type' => 'Signed Agreement',
            'category' => 'Legal',
            'verification_status' => 'Verified',
            'is_signed' => true,
            'uploaded_by' => auth()->id(),
            'signed_at' => now(),
        ]);
    }

    protected function decodeSignaturePayload(string $signatureData): string
    {
        if (! preg_match('/^data:image\/png;base64,(.+)$/i', $signatureData, $matches)) {
            throw ValidationException::withMessages([
                'signature' => 'Signature must be a valid PNG data URL.',
            ]);
        }

        $encoded = $matches[1];

        if (strlen($encoded) > self::MAX_SIGNATURE_BYTES) {
            throw ValidationException::withMessages([
                'signature' => 'Signature payload is too large.',
            ]);
        }

        $binary = base64_decode($encoded, true);

        if ($binary === false || strlen($binary) === 0) {
            throw ValidationException::withMessages([
                'signature' => 'Signature could not be decoded.',
            ]);
        }

        return $binary;
    }

    public function resolveDisk(Document $document): string
    {
        if ($document->disk) {
            return $document->disk;
        }

        if (str_starts_with($document->path, 'intake-documents/')) {
            return 'public';
        }

        return self::DISK;
    }

    public function assertCanView(User $user, Document $document): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ((int) $user->organization_id !== (int) $document->organization_id) {
            abort(403, 'You are not authorized to view this document.');
        }

        if (! $user->isEmployee()) {
            return;
        }

        $employee = Employee::where('user_id', $user->id)->first();

        if (! $employee) {
            abort(403, 'You are not authorized to view this document.');
        }

        $documentable = $document->documentable()->withoutGlobalScopes()->first();

        if (! $documentable) {
            abort(404);
        }

        if ($documentable instanceof Employee) {
            if ((int) $documentable->id !== (int) $employee->id) {
                abort(403, 'You are not authorized to view this document.');
            }

            return;
        }

        if ($documentable instanceof Client) {
            $assigned = $documentable->employees()
                ->withoutGlobalScopes()
                ->where('employees.id', $employee->id)
                ->exists();

            if (! $assigned) {
                abort(403, 'You are not authorized to view this document.');
            }

            return;
        }

        abort(403, 'You are not authorized to view this document.');
    }

    public function downloadResponse(Document $document): StreamedResponse
    {
        $disk = $this->resolveDisk($document);

        if (! Storage::disk($disk)->exists($document->path)) {
            abort(404, 'Document file not found.');
        }

                // Download under the name staff gave it ("Save as"), keeping the real extension.
        $ext = strtolower(pathinfo((string) ($document->original_filename ?: $document->path), PATHINFO_EXTENSION));
        $base = trim(str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', (string) $document->name));
        $filename = $base !== ''
            ? ($ext && ! str_ends_with(strtolower($base), '.'.$ext) ? $base.'.'.$ext : $base)
            : ($document->original_filename ?: basename($document->path));


        return Storage::disk($disk)->download($document->path, $filename);
    }
}