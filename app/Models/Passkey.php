<?php

namespace App\Models;

use Laravel\Passkeys\Passkey as BasePasskey;

/**
 * The package's passkey, with whose it is always read as a number. SQL Server
 * gives it back as text, which the package does not see as matching the user,
 * so it would refuse to remove their own passkey.
 *
 * @property int $user_id
 */
class Passkey extends BasePasskey
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'user_id' => 'integer',
        ];
    }
}
