<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTableRegistry;
use App\Services\AgentApi\AgentWriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Read side of the "software API" the SSHC agent orchestrator calls
 * (agents/datasource.py: GET {SOFTWARE_API_URL}/{table}, Bearer token).
 * See docs/SOFTWARE_API.md.
 */
class AgentTableController extends Controller
{
    public function __construct(
        private readonly AgentTableRegistry $registry,
        private readonly AgentWriteService $writes,
    ) {}

    /**
     * Write-back: POST {key, ...fields} (agents/writeback.py). Every write is recorded in
     * agent_actions; only tables in config('agent_api.applied') also create a record.
     * A repeated identical write returns 200 and is not recorded twice.
     */
    public function store(Request $request, string $table): JsonResponse
    {
        if (! in_array($table, config('agent_api.write_tables', []), true)) {
            return response()->json(['message' => "Table '{$table}' does not accept writes."], 404);
        }

        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);
        $fields = $request->except('key');

        if (strlen((string) json_encode($fields)) > config('agent_api.max_fields_bytes', 65536)) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        ['action' => $action, 'duplicate' => $duplicate] =
            $this->writes->record($request->user(), $table, $data['key'], $fields, $request->ip());

        Log::info('agent_api.write', [
            'user_id' => $request->user()->id, 'table' => $table, 'key' => $data['key'],
            'outcome' => $action->outcome, 'duplicate' => $duplicate, 'ip' => $request->ip(),
        ]);

        return response()->json([
            'id' => $action->id,
            'table' => $table,
            'key' => $data['key'],
            'outcome' => $action->outcome,
            'duplicate' => $duplicate,
        ], $duplicate ? 200 : 201);
    }

    /** Which tables are served, with their columns — for debugging and for Phase B discovery. */
    public function index(): JsonResponse
    {
        $tables = [];
        foreach ($this->registry->all() as $name => $table) {
            $tables[$name] = $table->columns();
        }

        return response()->json(['tables' => $tables]);
    }

    public function show(Request $request, string $table): JsonResponse
    {
        $definition = $this->registry->find($table);

        if (! $definition) {
            return response()->json(['message' => "Unknown table '{$table}'."], 404);
        }

        $started = microtime(true);
        $rows = $definition->fetch(AgentScope::forUser($request->user()));

        Log::info('agent_api.read', [
            'user_id' => $request->user()->id,
            'table' => $table,
            'rows' => count($rows),
            'ms' => (int) round((microtime(true) - $started) * 1000),
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'rows' => $rows,
            'meta' => ['table' => $table, 'count' => count($rows), 'generated_at' => now()->toIso8601String()],
        ]);
    }
}
