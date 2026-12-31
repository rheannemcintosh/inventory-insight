<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmItemRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ItemConfirmationController extends Controller
{
    /**
     * Confirm that an item's quantity is still right today, whatever it is. The
     * date never goes back, which it otherwise could for someone who has
     * travelled to where it is still yesterday.
     */
    public function update(ConfirmItemRequest $request, Item $item): RedirectResponse
    {
        $item->update([
            'accurate_on' => max($item->accurate_on->toDateString(), $request->validated('accurate_on')),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name confirmed.', ['name' => $item->name])]);

        return to_route('locations.show', $item->location_id);
    }
}
