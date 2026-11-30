<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Services\AgencyIdentityService;
use App\Services\EsignApiKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Staff Settings: issue / list / revoke org-scoped partner e-sign keys (live).
 * Sandbox Quick test on Swagger can still generate a disposable key the same way.
 */
class EsignApiKeyController extends Controller
{
    public function __construct(
        protected EsignApiKeyService $esignKeys,
        protected AgencyIdentityService $agencyIdentity,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeStaff($request);

        $orgId = $this->resolveOrganizationId($request);

        $keys = ApiKey::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (ApiKey $key) => $key->isEsignPartnerKey() || $key->hasScope(ApiKey::SCOPE_ESIGN))
            ->values()
            ->map(fn (ApiKey $key) => [
                'id' => $key->id,
                'name' => $key->name,
                'organization_id' => $key->organization_id,
                'active' => (bool) $key->active,
                'preview' => $this->preview($key->key),
                'last_used_at' => $key->last_used_at?->toDayDateTimeString(),
                'created_at' => $key->created_at?->toDayDateTimeString(),
            ]);

        return view('pages.settings.esign-api-keys', [
            'title' => 'Partner e-sign API',
            'settingsKey' => 'esign_api',
            'organizationId' => $orgId,
            'keys' => $keys,
        ]);
    }

    public function store(Request $request, EsignApiKeyService $esignKeys): JsonResponse
    {
        $this->authorizeStaff($request);

        $validated = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $orgId = (int) ($validated['organization_id'] ?? $this->resolveOrganizationId($request));
        if ($orgId < 1) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid',
                'message' => 'No organization available to scope this key.',
            ], 422);
        }

        if (! $this->canManageOrg($request, $orgId)) {
            return response()->json([
                'ok' => false,
                'error' => 'forbidden',
                'message' => 'You can only issue keys for your own organization.',
            ], 403);
        }

        try {
            $issued = $esignKeys->issue(
                $orgId,
                (string) ($validated['name'] ?? 'Partner e-sign'),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'E-sign API key created. Copy it now — the full value is not shown again.',
            'key' => $issued['plain'],
            'api_key_id' => $issued['api_key']->id,
            'organization_id' => $orgId,
            'name' => $issued['api_key']->name,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeStaff($request);

        $key = ApiKey::query()->whereKey($id)->firstOrFail();
        abort_unless($key->hasScope(ApiKey::SCOPE_ESIGN), 404);

        if (! $this->canManageOrg($request, (int) $key->organization_id)) {
            return response()->json([
                'ok' => false,
                'error' => 'forbidden',
                'message' => 'You can only revoke keys for your own organization.',
            ], 403);
        }

        $key->delete();

        return response()->json([
            'ok' => true,
            'message' => 'E-sign API key revoked.',
        ]);
    }

    private function authorizeStaff(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $user->isSuperAdmin()), 403);
    }

    private function resolveOrganizationId(Request $request): ?int
    {
        $user = $request->user();
        if ($user?->organization_id) {
            return (int) $user->organization_id;
        }

        return $this->agencyIdentity->primaryOrganization()?->id;
    }

    private function canManageOrg(Request $request, int $orgId): bool
    {
        $user = $request->user();
        if ($user?->isSuperAdmin()) {
            return true;
        }

        return $user && (int) $user->organization_id === $orgId;
    }

    private function preview(?string $key): string
    {
        $key = (string) $key;
        if (strlen($key) <= 14) {
            return str_repeat('•', max(strlen($key), 8));
        }

        return substr($key, 0, 10).'…'.substr($key, -4);
    }
}
