<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\Organization;
use Illuminate\Support\Str;
use InvalidArgumentException;

class EsignApiKeyService
{
    /**
     * @return array{api_key: ApiKey, plain: string}
     */
    public function issue(int $organizationId, string $name = 'Partner e-sign'): array
    {
        if (! Organization::query()->whereKey($organizationId)->exists()) {
            throw new InvalidArgumentException("Organization {$organizationId} does not exist.");
        }

        $plain = 'esign_'.Str::random(40);

        $apiKey = ApiKey::create([
            'organization_id' => $organizationId,
            'name' => $name !== '' ? $name : 'Partner e-sign',
            'key' => $plain,
            'active' => true,
            'scopes' => [ApiKey::SCOPE_ESIGN],
        ]);

        return ['api_key' => $apiKey, 'plain' => $plain];
    }
}
