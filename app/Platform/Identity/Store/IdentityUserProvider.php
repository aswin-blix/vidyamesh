<?php

namespace App\Platform\Identity\Store;

use Illuminate\Auth\EloquentUserProvider;

/**
 * Loads the signed-in user through the platform connection. A user is global,
 * and is needed before any tenant context has a user in it.
 */
class IdentityUserProvider extends EloquentUserProvider
{
    public function createModel()
    {
        return parent::createModel()->setConnection('platform');
    }
}
