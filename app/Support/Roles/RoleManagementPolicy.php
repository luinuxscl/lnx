<?php

namespace App\Support\Roles;

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Authorization rules for delegated role management.
 *
 * Who holds `lnx.manage_roles` can create, edit, delete, and restore custom
 * and template roles, but only with permissions the actor holds and only on
 * roles whose permissions are already a subset of their own (ADR 0004 §3),
 * so nobody can escalate themselves. Root is never restricted.
 */
class RoleManagementPolicy
{
    /**
     * Whether the actor may manage roles at all.
     */
    public function canManage(User $actor): bool
    {
        return $actor->isRoot() || $actor->can('lnx.manage_roles');
    }

    /**
     * Whether every permission in the list is one the actor holds.
     *
     * @param  array<int, string>  $permissions
     */
    public function withinActor(User $actor, array $permissions): bool
    {
        if ($actor->isRoot()) {
            return true;
        }

        $held = $actor->getAllPermissions()->pluck('name');

        return collect($permissions)
            ->every(fn (string $permission): bool => $held->contains($permission));
    }

    /**
     * Whether the actor may edit or delete the given role.
     *
     * System roles are never touchable, and neither is the role the actor
     * itself holds (except for root), which would allow granting oneself
     * permissions. The role's permissions must also be a subset of the
     * actor's own.
     */
    public function canTouch(User $actor, Role $role): bool
    {
        if ((bool) $role->getAttribute('is_system') || RoleEnum::tryFrom($role->name) !== null) {
            return false;
        }

        if (! $actor->isRoot() && $actor->roles->contains('name', $role->name)) {
            return false;
        }

        /** @var list<string> $rolePermissions */
        $rolePermissions = $role->permissions()->pluck('name')->all();

        return $this->canManage($actor) && $this->withinActor($actor, $rolePermissions);
    }
}
