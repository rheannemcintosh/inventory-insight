<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ItemPolicy
{
    /**
     * Only the user whose location an item is in can see it. Anyone else gets
     * a not found page, so they cannot tell it exists.
     */
    public function view(User $user, Item $item): Response
    {
        return $this->update($user, $item);
    }

    /**
     * Only the user whose location an item is in can change it. Anyone else
     * gets a not found page, so they cannot tell it exists. So does its own user
     * when it was deleted with its location a moment ago.
     */
    public function update(User $user, Item $item): Response
    {
        return $item->location?->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
