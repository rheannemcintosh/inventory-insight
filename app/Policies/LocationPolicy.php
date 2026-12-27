<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LocationPolicy
{
    /**
     * Only the user who owns a location can see it. Anyone else gets a not
     * found page, so they cannot tell it exists.
     */
    public function view(User $user, Location $location): Response
    {
        return $this->update($user, $location);
    }

    /**
     * Only the user who owns a location can change it or add something inside
     * it. Anyone else gets a not found page, so they cannot tell it exists.
     */
    public function update(User $user, Location $location): Response
    {
        return $location->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
