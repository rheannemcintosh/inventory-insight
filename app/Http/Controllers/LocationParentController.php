<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveLocationRequest;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class LocationParentController extends Controller
{
    /**
     * Move a location, and everything inside it, into a different one.
     */
    public function update(MoveLocationRequest $request, Location $location): RedirectResponse
    {
        $parent = $request->newParent();

        $request->saveOrExplain(fn (): bool => $location->parent()->associate($parent)->save());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name moved to :parent.', [
            'name' => $location->name,
            'parent' => $parent->name,
        ])]);

        return to_route('locations.show', $location);
    }
}
