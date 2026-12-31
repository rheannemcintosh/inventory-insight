<?php

namespace App\Support;

use App\Models\User;

/**
 * The changes made to a user's name and email.
 *
 * @extends History<User>
 */
final class AccountHistory extends History
{
    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'email' => __('Email address'),
        ];
    }
}
