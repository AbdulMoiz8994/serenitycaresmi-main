<?php

namespace App\Http\Controllers;

use App\Services\DocumentStorageService;
use App\Services\IdPhotoAgentService;
use App\Services\StaffAiAgentsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff & AI Agents UI for the Valora ID Photo agent — catch-up + audit history.
 */
class IdPhotoAgentController extends Controller
{
    public function index(Request $request, IdPhotoAgentService $agent, StaffAiAgentsService $staffAgents): View
    {
        $orgId = auth()->user()?->organization_id ? (int) auth()->user()->organization_id : null;
        $history = $agent->history($orgId, 15);

        return view('pages.staff-ai-agents.id-photo-agent', [
            'clientTabs' => DocumentStorageService::ID_PHOTO_CLIENT_TABS,
            'caregiverTabs' => DocumentStorageService::ID_PHOTO_CAREGIVER_TABS,
            'defaultClientTabs' => DocumentStorageService::ID_PHOTO_DEFAULT_CLIENT_TABS,
            'defaultCaregiverTabs' => DocumentStorageService::ID_PHOTO_DEFAULT_CAREGIVER_TABS,
            'initialRuns' => $history['runs'],
            'activeTab' => $request->query('tab') === 'history' ? 'history' : 'run',
            'agentCount' => $staffAgents->agents()->count(),
            'staffCount' => $staffAgents->staffUsers()->count(),
        ]);
    }

    public function run(Request $request, IdPhotoAgentService $agent): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:dry_run,run,queue'],
            'scope' => ['required', 'in:both,clients,caregivers'],
            'client_tabs' => ['nullable', 'array'],
            'client_tabs.*' => ['string', 'in:'.implode(',', array_keys(DocumentStorageService::ID_PHOTO_CLIENT_TABS))],
            'caregiver_tabs' => ['nullable', 'array'],
            'caregiver_tabs.*' => ['string', 'in:'.implode(',', array_keys(DocumentStorageService::ID_PHOTO_CAREGIVER_TABS))],
        ]);

        $clientTabs = array_values(array_filter(array_map('strval', $validated['client_tabs'] ?? [])));
        $caregiverTabs = array_values(array_filter(array_map('strval', $validated['caregiver_tabs'] ?? [])));

        $options = [
            'org_id' => auth()->user()?->organization_id ? (int) auth()->user()->organization_id : null,
            'user_id' => auth()->id(),
            'source' => 'staff',
            'dry_run' => $validated['mode'] === 'dry_run',
            'queue' => $validated['mode'] === 'queue',
            'all_statuses' => in_array('all', $clientTabs, true) || in_array('all', $caregiverTabs, true),
            'clients_only' => $validated['scope'] === 'clients',
            'caregivers_only' => $validated['scope'] === 'caregivers',
            'client_tabs' => $clientTabs !== [] ? $clientTabs : null,
            'caregiver_tabs' => $caregiverTabs !== [] ? $caregiverTabs : null,
        ];

        // Scope "all" only for the selected who-group
        if ($validated['scope'] === 'clients') {
            $options['all_statuses'] = in_array('all', $clientTabs, true);
        } elseif ($validated['scope'] === 'caregivers') {
            $options['all_statuses'] = in_array('all', $caregiverTabs, true);
        } else {
            // both: all only if both sides say all (or one side empty defaults)
            $options['all_statuses'] = false;
            if (in_array('all', $clientTabs, true)) {
                $options['client_tabs'] = ['all'];
            }
            if (in_array('all', $caregiverTabs, true)) {
                $options['caregiver_tabs'] = ['all'];
            }
        }

        $out = $agent->runCatchUp($options);
        $run = $out['run']->load(['items' => fn ($q) => $q->orderBy('id'), 'user:id,name,email']);
        $queued = (bool) ($out['queued'] ?? false);

        return response()->json([
            'ok' => true,
            'queued' => $queued,
            'message' => $this->completionMessage($run, $queued, $validated['mode']),
            'run' => $this->serializeRun($run, withItems: true),
            'result' => $out['result'] ?? null,
        ]);
    }

    protected function completionMessage(\App\Models\IdPhotoAgentRun $run, bool $queued, string $mode): string
    {
        if ($queued || $run->status === 'queued') {
            return 'ID Photo catch-up queued (#'.$run->id.'). Check History when the worker finishes.';
        }

        if ($mode === 'dry_run' || $run->mode === 'dry_run') {
            return sprintf(
                'Dry run finished (#%d) — %d candidate(s), %d with front ID, %d would update.',
                $run->id,
                $run->candidates,
                $run->with_id,
                $run->updated,
            );
        }

        return sprintf(
            'Catch-up finished (#%d) — %d photo(s) set, %d file missing, %d cannot read, %d with no ID.',
            $run->id,
            $run->updated,
            $run->file_missing ?? 0,
            $run->no_image,
            $run->no_id,
        );
    }

    public function history(Request $request): JsonResponse
    {
        $orgId = auth()->user()?->organization_id ? (int) auth()->user()->organization_id : null;
        $page = max(1, (int) $request->query('page', 1));
        $runs = \App\Models\IdPhotoAgentRun::query()
            ->with(['user:id,name,email'])
            ->withCount('items')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'page', $page);

        return response()->json([
            'ok' => true,
            'runs' => collect($runs->items())->map(fn ($r) => $this->serializeRun($r, withItems: false))->values(),
            'meta' => [
                'current_page' => $runs->currentPage(),
                'last_page' => $runs->lastPage(),
                'total' => $runs->total(),
            ],
        ]);
    }

    public function showRun(int $run, IdPhotoAgentService $agent): JsonResponse
    {
        $orgId = auth()->user()?->organization_id ? (int) auth()->user()->organization_id : null;
        $model = $agent->runDetail($run, $orgId);

        return response()->json([
            'ok' => true,
            'run' => $this->serializeRun($model, withItems: true),
        ]);
    }

    protected function serializeRun(\App\Models\IdPhotoAgentRun $run, bool $withItems): array
    {
        $data = [
            'id' => $run->id,
            'source' => $run->source,
            'source_label' => $run->sourceLabel(),
            'mode' => $run->mode,
            'scope' => $run->scope,
            'status' => $run->status,
            'filters' => $run->filters,
            'candidates' => $run->candidates,
            'with_id' => $run->with_id,
            'updated' => $run->updated,
            'no_image' => $run->no_image,
            'file_missing' => $run->file_missing ?? 0,
            'skipped_back_only' => $run->skipped_back_only,
            'no_id' => $run->no_id,
            'items_count' => $run->items_count,
            'error_message' => $run->error_message,
            'started_at' => optional($run->started_at)->toIso8601String(),
            'finished_at' => optional($run->finished_at)->toIso8601String(),
            'created_at' => optional($run->created_at)->toIso8601String(),
            'user' => $run->user ? [
                'id' => $run->user->id,
                'name' => trim((string) ($run->user->name ?? '')) ?: $run->user->email,
            ] : null,
        ];

        if ($withItems) {
            $data['items'] = $run->items->map(fn ($i) => [
                'id' => $i->id,
                'subject_type' => $i->subject_type,
                'chart_kind' => $i->chartKind(),
                'subject_id' => $i->subject_id,
                'subject_name' => $i->subject_name,
                'subject_status' => $i->subject_status,
                'outcome' => $i->outcome,
                'outcome_label' => $i->outcomeLabel(),
                'document_id' => $i->document_id,
                'document_name' => $i->document_name,
                'photo_path' => $i->photo_path,
                'detail' => $i->detail,
                'chart_url' => $i->subject_type === 'Employee'
                    ? route('caregivers.show', $i->subject_id)
                    : route('clients.show', $i->subject_id),
            ])->values();
        }

        return $data;
    }
}
