<?php

namespace App\Http\Controllers;

use App\Collections\LocationCollection;
use App\Enums\ItemUse;
use App\Enums\LocationKind;
use App\Http\Requests\StorePlaceRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Models\Item;
use App\Models\Location;
use App\Support\ItemDetails;
use App\Support\LocationHistory;
use App\Support\Timestamps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    /**
     * Show the user's places in name order.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('locations/Index', [
            'places' => $request->user()->places()->get()->inNameOrder()
                ->map(fn (Location $place): array => $place->only(['id', 'name', 'description'])),
        ]);
    }

    /**
     * Create a place, the only kind of location that is not inside another.
     */
    public function store(StorePlaceRequest $request): RedirectResponse
    {
        $request->saveOrExplain(fn (): Location => $request->user()->locations()->create([
            ...$request->validated(),
            'kind' => LocationKind::Place,
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Place created.')]);

        return to_route('locations.index');
    }

    /**
     * Show a location with when it was created and last updated, what is
     * directly inside it in name order, the path to it, the kinds that can be
     * added to it, which is none for a box, and the kinds it can be changed to,
     * which is none for a place or a room. It also has how many locations and
     * items would be deleted with it, and a place or a room has the tree of
     * everything inside it. Every kind has the items directly in it, in name
     * order, and the types of use to choose from when adding one. Where it can
     * be moved to, and where its items can be, are only worked out when asked
     * for, as they need all of the user's locations.
     */
    public function show(Location $location): Response
    {
        $location->loadEverythingInside();

        return Inertia::render('locations/Show', [
            'location' => [
                'id' => $location->id,
                'name' => $location->name,
                'description' => $location->description,
                'kindLabel' => $location->kind->label(),
            ],
            'timestamps' => Timestamps::of($location),
            'path' => $location->path()
                ->map(fn (Location $step): array => $step->only(['id', 'name'])),
            'children' => $location->children->inNameOrder()
                ->map(fn (Location $child): array => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'description' => $child->description,
                    'kindLabel' => $child->kind->label(),
                ]),
            'tree' => in_array($location->kind, [LocationKind::Place, LocationKind::Room], true) ? $this->treeInside($location) : null,
            'kinds' => $this->kindOptions($location->kind->containableKinds()),
            'edit' => [
                'kind' => $location->kind->value,
                'kinds' => $this->kindOptions($location->possibleKinds()),
            ],
            'items' => $location->items->inNameOrder()
                ->map(fn (Item $item): array => ItemDetails::of($item)),
            'itemUses' => array_map(fn (ItemUse $use): array => [
                'value' => $use->value,
                'label' => $use->label(),
                'example' => $use->example(),
            ], ItemUse::cases()),
            'insideCount' => $location->countInside(),
            'insideItemCount' => $location->countItemsInside(),
            'destinations' => Inertia::optional(fn (): array => $this->destinationOptions($location->possibleParents())),
            'itemDestinations' => Inertia::optional(fn (): array => $this->destinationOptions($location->possibleItemDestinations())),
        ]);
    }

    /**
     * Show each change made to a location, and what came and went directly
     * inside it, newest first, with the path to it.
     */
    public function history(Location $location, LocationHistory $history): Response
    {
        return Inertia::render('locations/History', [
            'location' => $location->only(['id', 'name']),
            'path' => $location->path()
                ->map(fn (Location $step): array => $step->only(['id', 'name'])),
            'entries' => $history->of($location),
        ]);
    }

    /**
     * Change a location's details, leaving it and everything inside it where
     * they are.
     */
    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        $request->saveOrExplain(fn (): bool => $location->update($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name updated.', ['name' => $location->name])]);

        return to_route('locations.show', $location);
    }

    /**
     * Delete a location and everything inside it, then show the location it
     * was inside. One that is already gone and one that belongs to another
     * user get the same answer, so nobody can tell that the other user's exists.
     */
    public function destroy(Request $request, string $location): RedirectResponse
    {
        $location = $request->user()->locations()->find($location);

        if ($location === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('That location can\'t be found. It may have already been deleted.')]);

            return to_route('locations.index');
        }

        $location->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $location->name])]);

        return $location->parent_id === null
            ? to_route('locations.index')
            : to_route('locations.show', $location->parent_id);
    }

    /**
     * Everything inside a location, each with the items in it and what is
     * inside it in turn, and every level in name order. The location's own items
     * are left out, as its page already lists them.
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
                'items' => array_values($child->items->inNameOrder()
                    ->map(fn (Item $item): array => $item->only(['id', 'name', 'quantity']))->all()),
                'children' => $this->treeInside($child),
            ])->all());
    }

    /**
     * @param  list<LocationKind>  $kinds
     * @return list<array{value: string, label: string}>
     */
    private function kindOptions(array $kinds): array
    {
        return array_map(fn (LocationKind $kind): array => [
            'value' => $kind->value,
            'label' => $kind->label(),
        ], $kinds);
    }

    /**
     * @return array<int, array{id: int, path: array<int, string>}>
     */
    private function destinationOptions(LocationCollection $locations): array
    {
        return $locations->map(fn (Location $location): array => [
            'id' => $location->id,
            'path' => $location->path()->pluck('name')->all(),
        ])->all();
    }
}
