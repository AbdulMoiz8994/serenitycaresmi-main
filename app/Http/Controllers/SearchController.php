<?php

namespace App\Http\Controllers;

use App\Services\QuickSearchService;
use Illuminate\Http\Request;

/**
 * Search (rebuilt Sep 30 2026). The old version crashed and was written to match caregiver SSNs.
 * Now: permission-aware, never matches SSN / Medicaid / member IDs, never shows dollar amounts.
 */
class SearchController extends Controller
{
    public function __construct(protected QuickSearchService $search) {}

    /** GET /search/quick?q= — the header search box (JSON). */
    public function quick(Request $request)
    {
        $q = (string) $request->query('q', '');

        return response()->json(['q' => $q, 'groups' => $this->search->search($request->user(), $q)])
            ->header('Cache-Control', 'no-store');
    }

    /** GET /search?q= — full results page (Enter in the search box with nothing selected). */
    public function globalSearch(Request $request)
    {
        $q = trim((string) ($request->query('q') ?? $request->query('query', '')));

        return view('pages.search.results', [
            'title' => 'Search',
            'q' => $q,
            'groups' => $this->search->search($request->user(), $q),
        ]);
    }
}
