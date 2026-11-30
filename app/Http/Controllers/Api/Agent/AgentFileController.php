<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Services\AgentApi\Compass\CompassFileIngestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * POST /api/software/v1/files — a file the agent downloaded from a portal (today: DAAA Compass).
 * multipart: file, kind, [agent], [period]. Needs the agent-api:write ability.
 */
class AgentFileController extends Controller
{
    public function __construct(private readonly CompassFileIngestService $ingest) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,csv,txt'],
            'kind' => ['required', Rule::in(CompassFileIngestService::KINDS)],
            'agent' => ['nullable', 'string', 'max:40'],
            'period' => ['nullable', 'string', 'max:20'],
            // ichat_result: who the report is about, and when the search was run
            'person' => ['nullable', 'string', 'max:100'],
            'caregiver_id' => ['nullable', 'integer'],
            'searched_on' => ['nullable', 'date'],
        ]);

        $result = $this->ingest->ingest($request->user(), $request->file('file'), [
            'kind' => $data['kind'],
            'agent' => $data['agent'] ?? null,
            'period' => $data['period'] ?? null,
            'person' => $data['person'] ?? null,
            'caregiver_id' => $data['caregiver_id'] ?? null,
            'searched_on' => $data['searched_on'] ?? null,
            'ip' => $request->ip(),
        ]);
        $action = $result['action'];

        Log::info('agent_api.file', [
            'user_id' => $request->user()->id, 'kind' => $data['kind'], 'action_id' => $action->id,
            'client_id' => $action->subject_id, 'duplicate' => $result['duplicate'],
        ]);

        return response()->json([
            'id' => $action->id,
            'duplicate' => $result['duplicate'],
            'client_id' => $action->subject_type === 'client' ? $action->subject_id : null,
            'caregiver_id' => $action->subject_type === 'caregiver' ? $action->subject_id : null,
            'document_id' => $action->applied_id,
            'problem' => $action->apply_error,
            'parsed' => $result['parsed'] ? array_diff_key($result['parsed'], ['services' => 1]) : null,
            'proposal' => $result['proposal'] ? ['id' => $result['proposal']->id, 'outcome' => $result['proposal']->outcome] : null,
        ], $result['duplicate'] ? 200 : 201);
    }
}
