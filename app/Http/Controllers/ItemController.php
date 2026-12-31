<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ItemController extends Controller
{
    /**
     * Add an item to a location.
     */
    public function store(StoreItemRequest $request, Location $location): RedirectResponse
    {
        $item = new Item($request->validated());
        $item->location()->associate($location);

        $request->saveOrExplain(fn (): bool => $item->save());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $item->name])]);

        return to_route('locations.show', $location);
    }

    /**
     * Correct an item's name or type of use, leaving its quantity and the date
     * that was right.
     */
    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        $request->saveOrExplain(fn (): bool => $item->update($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name updated.', ['name' => $item->name])]);

        return to_route('locations.show', $item->location_id);
    }
}
