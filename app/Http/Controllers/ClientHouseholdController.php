<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\ClientHousehold;
use Illuminate\Http\Request;

/** Saves the Household & benefits card on the client Demographics tab (Sep 2026). */
class ClientHouseholdController extends Controller
{
    public function update(Request $request, int $id)
    {
        $client = Client::findOrFail($id);
        $client->update(['household_details' => ClientHousehold::clean($request->input('household', []))]);

        return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'demographics'])
            ->with('success', 'Household & benefits saved.');
    }
}
