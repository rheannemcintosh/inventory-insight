<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateItemQuantityRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ItemQuantityController extends Controller
{
    /**
     * Change how many of an item there are, and the date that was right.
     */
    public function update(UpdateItemQuantityRequest $request, Item $item): RedirectResponse
    {
        $item->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name updated.', ['name' => $item->name])]);

        return to_route('locations.show', $item->location_id);
    }
}
