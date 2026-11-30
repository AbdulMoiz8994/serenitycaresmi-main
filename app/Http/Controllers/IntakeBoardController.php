<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\Intake\IntakeBoardService;
use Illuminate\Http\Request;

/**
 * Clients → Pending → Intake board (Oct 2026). The page loads the cards as
 * JSON; every button posts one action id back. The service only runs an
 * action that is on the client's card at that moment.
 */
class IntakeBoardController extends Controller
{
    public function __construct(private IntakeBoardService $board) {}

    /** All pending cards (registry clients are location-scoped by the model's global scopes). */
    public function data(Request $request)
    {
        return response()->json(['cards' => $this->board->board(), 'today' => now()->toDateString()]);
    }

    public function act(Request $request, $id)
    {
        $client = Client::findOrFail($id); // location-scoped: staff only reach clients they can see
        $this->authorize('update', $client);

        $request->validate([
            'action' => ['required', 'string', 'max:40'],
            'body' => ['nullable', 'string', 'max:2000'],
            'date' => ['nullable', 'date'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:160'],
            'champs' => ['nullable', 'string', 'max:20'],
            'fax' => ['nullable', 'string', 'max:30'],
            'step' => ['nullable', 'string', 'max:20'],
            'file' => ['nullable', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,heic,tif,tiff'],
        ]);

        try {
            $res = $this->board->act(
                $client,
                (string) $request->input('action'),
                $request->only(['body', 'date', 'name', 'phone', 'email', 'champs', 'step', 'fax']),
                $request->file('file'),
                $request->user()
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Something went wrong. Nothing was changed. ('.class_basename($e).')'], 500);
        }

        $fresh = Client::find($client->id);

        return response()->json($res + [
            'card' => $fresh ? $this->board->cardFor($fresh) : null,
        ], $res['ok'] ? 200 : 422);
    }
}