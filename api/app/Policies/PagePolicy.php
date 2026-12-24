<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Writers and editors may both work on a page. Only an editor may put one online that the checks held back. */
final class PagePolicy
{
    public function edit(User $user): bool
    {
        return $user->tokenCan('edit');
    }

    public function publish(User $user): bool
    {
        return $user->role === Role::Editor && $user->tokenCan('publish');
    }
}
