<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Models\Item;
use App\Models\Location;
use App\Support\ItemHistory;
use App\Support\Timestamps;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
     * Show when an item was created and last updated, and each change made to
     * it, newest first, with the path to the location it is in.
     */
    public function history(Item $item, ItemHistory $history): Response
    {
        return Inertia::render('items/History', [
            'item' => $item->only(['id', 'name']),
            'location' => $item->location->only(['id', 'name']),
            'path' => $item->location->path()
                ->map(fn (Location $step): array => $step->only(['id', 'name'])),
            'timestamps' => Timestamps::of($item),
            'entries' => $history->of($item),
        ]);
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

    /**
     * Delete an item from a location, and stay on the location's page. The
     * address has the location, as an item that is already gone cannot say
     * which page that is. One that is gone or was moved, and one that belongs
     * to another user, get the same answer, so nobody can tell that the other
     * user's exists.
     */
    public function destroy(Request $request, string $location, string $item): RedirectResponse
    {
        $found = $request->user()->locations()->find($location)?->items()->find($item);

        try {
            $found?->delete();
        } catch (ModelNotFoundException) {
            // Deleted in another tab since it was found.
            $found = null;
        }

        Inertia::flash('toast', $found === null
            ? ['type' => 'error', 'message' => __('That item can\'t be found. It may have already been moved or deleted.')]
            : ['type' => 'success', 'message' => __(':name deleted.', ['name' => $found->name])]);

        // The location could have been deleted too, and with it the item.
        return $request->user()->locations()->whereKey($location)->exists()
            ? to_route('locations.show', $location)
            : to_route('locations.index');
    }
}
