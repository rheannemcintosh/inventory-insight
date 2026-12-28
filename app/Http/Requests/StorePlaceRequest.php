<?php

namespace App\Http\Requests;

use App\Models\Location;

class StorePlaceRequest extends LocationRequest
{
    protected function parentLocation(): ?Location
    {
        return null;
    }
}
