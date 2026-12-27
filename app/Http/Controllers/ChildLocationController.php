<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChildLocationRequest;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ChildLocationController extends Controller
{
    /**
     * Create a location inside another one, belonging to the same user.
     */
    public function store(StoreChildLocationRequest $request, Location $location): RedirectResponse
    {
        $child = new Location($request->validated());
        $child->user()->associate($request->user());
        $child->parent()->associate($location);

        $request->saveOrExplain(fn (): bool => $child->save());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $child->name])]);

        return to_route('locations.show', $location);
    }
}
