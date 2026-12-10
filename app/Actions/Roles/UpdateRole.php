<?php

namespace App\Actions\Roles;

use App\Actions\RecordAdministrativeActivity;
use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UpdateRole
{
    /**
     * Update a custom role's label, description, and declared permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function handle(User $actor, Role $role, string $label, ?string $description = null, array $permissions = []): Role
    {
        abort_unless($actor->hasRole(RoleEnum::Root), 403);
        abort_if((bool) $role->getAttribute('is_system') || RoleEnum::tryFrom($role->name) !== null, 403);

        $label = trim($label);

        if ($label === '') {
            throw ValidationException::withMessages([
                'label' => __('The role label is required.'),
            ]);
        }

        $normalizedPermissions = $this->validatePermissions($permissions);
        $cleanDescription = $description !== null && trim($description) !== '' ? trim($description) : null;

        return DB::transaction(function () use ($actor, $role, $label, $cleanDescription, $normalizedPermissions): Role {
            /** @var list<string> $beforePermissions */
            $beforePermissions = $role->permissions()->pluck('name')->sort()->values()->all();
            $before = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $beforePermissions,
            ];

            $role->forceFill([
                'label' => $label,
                'description' => $cleanDescription,
            ])->save();

            $role->syncPermissions($normalizedPermissions);

            $after = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $normalizedPermissions,
            ];

            app(RecordAdministrativeActivity::class)->handle(
                $actor,
                AdministrativeAction::RoleUpdated,
                $role,
                $before,
                $after,
            );

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->refresh();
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
