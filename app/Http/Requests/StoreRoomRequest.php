<?php

namespace App\Http\Requests;

use App\Models\Location;

class StoreRoomRequest extends LocationRequest
{
    protected function parentLocation(): ?Location
    {
        return null;
    }
}
