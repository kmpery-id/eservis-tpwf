<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isKepalaToko();
    }

    public function create(User $actor): bool
    {
        return $actor->isKepalaToko();
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->isKepalaToko();
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->isKepalaToko();
    }
}
