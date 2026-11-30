<?php

namespace App\Services\AgentApi;

use App\Services\AgentApi\Tables\AuthorizationsTable;
use App\Services\AgentApi\Tables\BillingPeriodsTable;
use App\Services\AgentApi\Tables\CaregiversChampsTable;
use App\Services\AgentApi\Tables\CaregiversIchatTable;
use App\Services\AgentApi\Tables\CaregiversTable;
use App\Services\AgentApi\Tables\ChampsEnrollmentsTable;
use App\Services\AgentApi\Tables\ChampsStatusTable;
use App\Services\AgentApi\Tables\ClientsTable;
use App\Services\AgentApi\Tables\ComplianceFormsTable;
use App\Services\AgentApi\Tables\CredentialsTable;
use App\Services\AgentApi\Tables\EvvVisitsTable;
use App\Services\AgentApi\Tables\OnholdTable;
use App\Services\AgentApi\Tables\ProviderLinkageTable;
use App\Services\AgentApi\Tables\ReassessmentsTable;

/**
 * The orchestrator tables this API serves. Anything not listed returns 404, and the
 * orchestrator then falls back to its sample CSV for that table — so a table is only
 * "real" for the agents once it is registered here.
 */
class AgentTableRegistry
{
    /** @var array<int,class-string<AgentTable>> */
    private const TABLES = [
        AuthorizationsTable::class,
        BillingPeriodsTable::class,
        CaregiversChampsTable::class,
        CaregiversIchatTable::class,
        CaregiversTable::class,
        ChampsEnrollmentsTable::class,
        ChampsStatusTable::class,
        ClientsTable::class,
        ComplianceFormsTable::class,
        CredentialsTable::class,
        EvvVisitsTable::class,
        OnholdTable::class,
        ProviderLinkageTable::class,
        ReassessmentsTable::class,
    ];

    /** @return array<string,AgentTable> keyed by table name */
    public function all(): array
    {
        $tables = [];
        foreach (self::TABLES as $class) {
            $table = app($class);
            $tables[$table->name()] = $table;
        }

        return $tables;
    }

    public function find(string $name): ?AgentTable
    {
        return $this->all()[$name] ?? null;
    }
}
