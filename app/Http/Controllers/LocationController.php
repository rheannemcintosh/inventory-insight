<?php

namespace App\Http\Controllers;

use App\Enums\LocationKind;
use App\Http\Requests\StoreRoomRequest;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    /**
     * Show the user's rooms in name order.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('locations/Index', [
            'rooms' => $request->user()->rooms()->get()->inNameOrder()
                ->map(fn (Location $room): array => $room->only(['id', 'name', 'description'])),
        ]);
    }

    /**
     * Create a room, the only kind of location that is not inside another.
     */
    public function store(StoreRoomRequest $request): RedirectResponse
    {
        $request->saveOrExplain(fn (): Location => $request->user()->locations()->create([
            ...$request->validated(),
            'kind' => LocationKind::Room,
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room created.')]);

        return to_route('locations.index');
    }
}
