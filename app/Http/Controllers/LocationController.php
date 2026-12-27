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

    /**
     * Show a location with what is directly inside it in name order, the path
     * to it and the kinds that can be added to it, which is none for a box. A
     * room also has the tree of everything inside it.
     */
    public function show(Location $location): Response
    {
        $isRoom = $location->kind === LocationKind::Room;

        if ($isRoom) {
            $location->loadEverythingInside();
        }

        return Inertia::render('locations/Show', [
            'location' => [
                'id' => $location->id,
                'name' => $location->name,
                'description' => $location->description,
                'kindLabel' => $location->kind->label(),
            ],
            'path' => $location->path()
                ->map(fn (Location $step): array => $step->only(['id', 'name'])),
            'children' => $location->children->inNameOrder()
                ->map(fn (Location $child): array => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'description' => $child->description,
                    'kindLabel' => $child->kind->label(),
                ]),
            'tree' => $isRoom ? $this->treeInside($location) : null,
            'kinds' => array_map(fn (LocationKind $kind): array => [
                'value' => $kind->value,
                'label' => $kind->label(),
            ], $location->kind->containableKinds()),
        ]);
    }

    /**
     * Everything inside a location, each with what is inside it in turn, and
     * every level in name order.
     *
     * @return list<array<string, mixed>>
     */
    private function treeInside(Location $location): array
    {
        return array_values($location->children->inNameOrder()
            ->map(fn (Location $child): array => [
                'id' => $child->id,
                'name' => $child->name,
                'description' => $child->description,
                'kind' => $child->kind->value,
                'kindLabel' => $child->kind->label(),
                'children' => $this->treeInside($child),
            ])->all());
    }
}
