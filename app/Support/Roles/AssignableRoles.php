<?php

namespace App\Support\Roles;

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

class AssignableRoles
{
    /**
     * Roles the given actor is allowed to assign to another user.
     *
     * Root is never assignable. Superusers can assign every other role;
     * everyone else can only assign roles whose permissions are a subset
     * of their own effective permissions.
     *
     * @return Collection<int, Role>
     */
    public function for(User $actor): Collection
    {
        $roles = Role::query()
            ->with('permissions')
            ->where('name', '!=', RoleEnum::Root->value)
            ->orderBy('name')
            ->get();

        if ($actor->hasRole(RoleEnum::Root)) {
            return $roles;
        }

        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();

        return $roles
            ->filter(fn (Role $role): bool => $role->permissions->pluck('name')->diff($actorPermissions)->isEmpty())
            ->values();
    }

    /**
     * Determine whether the actor may assign the given role name.
     *
     * An empty or null role (no role) is always allowed.
     */
    public function allows(User $actor, ?string $roleName): bool
    {
        if ($roleName === null || $roleName === '') {
            return true;
        }

        if ($roleName === RoleEnum::Root->value) {
            return false;
        }

        return $this->for($actor)->contains('name', $roleName);
    }

    /**
     * Human-readable label for a role model or role name.
     */
    public function label(Role|string $role): string
    {
        if (is_string($role)) {
            $model = Role::query()->where('name', $role)->first(['name', 'label']);

            if ($model instanceof Role) {
                $label = $model->getAttribute('label');

                if (is_string($label) && $label !== '') {
                    return $label;
                }
            }

            $enum = RoleEnum::tryFrom($role);

            return $enum !== null ? __($enum->label()) : $role;
        }

        $label = $role->getAttribute('label');

        if (is_string($label) && $label !== '') {
            return $label;
        }

        $enum = RoleEnum::tryFrom($role->name);

        return $enum !== null ? __($enum->label()) : $role->name;
    }
}
