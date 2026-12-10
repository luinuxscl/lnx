<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles\AssignableRoles;

class UserPolicy
{
    /**
     * Determine whether the user can view the list of users.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('lnx.view_users');
    }

    /**
     * Determine whether the user can view the given user.
     */
    public function view(User $user, User $model): bool
    {
        return $user->can('lnx.view_users');
    }

    /**
     * Determine whether the user can create users.
     */
    public function create(User $user): bool
    {
        return $user->can('lnx.manage_users');
    }

    /**
     * Determine whether the user can create an account directly, already verified.
     *
     * Only superusers may bypass the invitation flow and confirm the email.
     */
    public function createDirectly(User $user): bool
    {
        return $user->isRoot();
    }

    /**
     * Determine whether the user can update the given user.
     */
    public function update(User $user, User $model): bool
    {
        return $this->canManage($user, $model);
    }

    /**
     * Determine whether the user can delete the given user.
     */
    public function delete(User $user, User $model): bool
    {
        return ! $user->is($model) && $this->canManage($user, $model);
    }

    public function suspend(User $user, User $model): bool
    {
        return ! $user->is($model) && $this->canManage($user, $model);
    }

    public function reactivate(User $user, User $model): bool
    {
        return ! $user->is($model) && $this->canManage($user, $model);
    }

    protected function canManage(User $actor, User $model): bool
    {
        if (! $actor->can('lnx.manage_users')) {
            return false;
        }

        if ($model->isRoot()) {
            return false;
        }

        return $actor->isRoot() || app(AssignableRoles::class)->allows($actor, $model->roleName());
    }
}
