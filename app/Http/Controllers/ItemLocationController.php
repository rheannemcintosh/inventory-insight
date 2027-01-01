<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveItemRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ItemLocationController extends Controller
{
    /**
     * Move an item to a different location, then show the one it was in, so
     * that the user can carry on with what else is there.
     */
    public function update(MoveItemRequest $request, Item $item): RedirectResponse
    {
        $from = $item->location;
        $to = $request->newLocation();

        $request->saveOrExplain(fn (): bool => $item->location()->associate($to)->save());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name moved to :location.', [
            'name' => $item->name,
            'location' => $to->name,
        ])]);

        return to_route('locations.show', $from);
    }
}
