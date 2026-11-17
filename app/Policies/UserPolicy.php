<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, ['owner', 'manager'], true);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->isOwner() || ($actor->id !== $target->id && $actor->isManager() && in_array($target->role, ['staff', 'user'], true));
    }

    public function delete(User $actor, User $target): bool
    {
        return ! $target->isOwner() && $this->update($actor, $target);
    }
}
