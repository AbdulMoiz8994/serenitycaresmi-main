<?php

namespace App\Http\Controllers;

use App\Models\AgentAction;
use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Services\AgentApi\AgentActionApplier;
use App\Services\StaffAiAgentsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Staff → AI Agents → "Agent activity": everything the agent orchestrator wrote through the
 * software API, and the approve / reject queue for proposed changes to real data.
 */
class AgentActionsController extends Controller
{
    private const FILTERS = [
        'pending' => AgentAction::OUTCOME_PENDING_REVIEW,
        'applied' => AgentAction::OUTCOME_APPLIED,
        'recorded' => AgentAction::OUTCOME_RECORDED,
        'rejected' => AgentAction::OUTCOME_REJECTED,
        'failed' => AgentAction::OUTCOME_FAILED,
    ];

    public function __construct(
        private readonly StaffAiAgentsService $agents,
        private readonly AgentActionApplier $applier,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $orgId = $this->agents->organizationId();
        $filter = array_key_exists($request->query('status'), self::FILTERS) ? $request->query('status') : 'pending';

        $base = AgentAction::query()->where('organization_id', $orgId);
        $counts = (clone $base)->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome');

        $actions = (clone $base)
            ->where('outcome', self::FILTERS[$filter])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $clients = Client::withoutGlobalScopes()->whereIn('id', $actions->where('subject_type', 'client')->pluck('subject_id'))->get()->keyBy('id');
        $caregivers = Employee::withoutGlobalScopes()->whereIn('id', $actions->where('subject_type', 'caregiver')->pluck('subject_id'))->get()->keyBy('id');

        return view('pages.staff-ai-agents.activity', [
            'title' => 'Agent activity',
            'filter' => $filter,
            'filters' => array_keys(self::FILTERS),
            'counts' => $counts,
            'actions' => $actions,
            'clients' => $clients,
            'caregivers' => $caregivers,
        ]);
    }

    public function approve(AgentAction $action): RedirectResponse
    {
        $this->ownAction($action);
        $result = $this->applier->approve($action, auth()->user());

        return back()->with(
            $result->outcome === AgentAction::OUTCOME_APPLIED ? 'success' : 'error',
            $result->outcome === AgentAction::OUTCOME_APPLIED
                ? 'Change approved and applied.'
                : 'Could not apply the change: '.$result->apply_error,
        );
    }

    public function reject(Request $request, AgentAction $action): RedirectResponse
    {
        $this->ownAction($action);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:250']]);
        $this->applier->reject($action, auth()->user(), $data['note'] ?? null);

        return back()->with('success', 'Proposal rejected. Nothing was changed.');
    }

    /** Download a file the agent uploaded (from the client's documents, or the agent inbox). */
    public function file(AgentAction $action)
    {
        $this->authorize('viewAny', User::class);
        $this->ownAction($action);
        abort_unless($action->table_name === 'files', 404);

        if ($action->applied_type === \App\Models\Document::class && ($document = \App\Models\Document::find($action->applied_id))) {
            return app(\App\Services\DocumentStorageService::class)->downloadResponse($document);
        }

        $path = \App\Services\AgentApi\Compass\CompassFileIngestService::inboxPath($action);
        abort_unless($path, 404);

        return \Illuminate\Support\Facades\Storage::disk(\App\Services\DocumentStorageService::DISK)
            ->download($path, $action->fields['filename'] ?? basename($path));
    }

    private function ownAction(AgentAction $action): void
    {
        abort_unless((int) $action->organization_id === (int) $this->agents->organizationId(), 404);
    }
}
