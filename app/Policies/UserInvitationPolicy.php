<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserInvitation;

class UserInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lnx.invite_users');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, UserInvitation $invitation): bool
    {
        return $this->viewAny($user);
    }
}
