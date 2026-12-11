<?php

namespace App\Actions\Roles;

use App\Actions\RecordAdministrativeActivity;
use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Roles\RoleManagementPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateRole
{
    /**
     * Create a new custom role with the given declared permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function handle(User $actor, string $label, ?string $description = null, array $permissions = []): Role
    {
        abort_unless(app(RoleManagementPolicy::class)->canManage($actor), 403);

        $label = trim($label);

        if ($label === '') {
            throw ValidationException::withMessages([
                'label' => __('The role label is required.'),
            ]);
        }

        $name = Str::slug($label, '_');

        if ($name === '') {
            throw ValidationException::withMessages([
                'label' => __('The role label must produce a valid identifier.'),
            ]);
        }

        if (RoleEnum::tryFrom($name) !== null) {
            throw ValidationException::withMessages([
                'label' => __('This role name is reserved.'),
            ]);
        }

        if (Role::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages([
                'label' => __('A role with this name already exists.'),
            ]);
        }

        $normalizedPermissions = $this->validatePermissions($permissions);

        if (! app(RoleManagementPolicy::class)->withinActor($actor, $normalizedPermissions)) {
            throw ValidationException::withMessages([
                'permissions' => __('You can only grant permissions you hold.'),
            ]);
        }

        $cleanDescription = $description !== null && trim($description) !== '' ? trim($description) : null;

        return DB::transaction(function () use ($actor, $name, $label, $cleanDescription, $normalizedPermissions): Role {
            $role = Role::query()->create([
                'name' => $name,
                'guard_name' => config('auth.defaults.guard', 'web'),
                'is_system' => false,
                'label' => $label,
                'description' => $cleanDescription,
            ]);

            $role->syncPermissions($normalizedPermissions);

            app(RecordAdministrativeActivity::class)->handle(
                $actor,
                AdministrativeAction::RoleCreated,
                $role,
                [],
                [
                    'label' => $role->getAttribute('label'),
                    'description' => $role->getAttribute('description'),
                    'permissions' => $normalizedPermissions,
                ],
            );

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role;
        });
    }

    /**
     * @param  array<int, string>  $permissions
     * @return list<string>
     */
    private function validatePermissions(array $permissions): array
    {
        $normalized = array_values(array_unique(array_filter(
            $permissions,
            fn (string $permission): bool => $permission !== '',
        )));
        sort($normalized);

        $declared = array_keys(app(PermissionRegistry::class)->definitions());

        if (array_diff($normalized, $declared) !== []) {
            throw ValidationException::withMessages([
                'permissions' => __('One or more selected permissions are not declared.'),
            ]);
        }

        return $normalized;
    }
}
