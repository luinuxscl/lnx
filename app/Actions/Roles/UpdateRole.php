<?php

namespace App\Actions\Roles;

use App\Actions\RecordAdministrativeActivity;
use App\Enums\AdministrativeAction;
use App\Enums\RoleTemplateState;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use App\Support\Roles\RoleManagementPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UpdateRole
{
    /**
     * Update a custom or template role's metadata and declared permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function handle(User $actor, Role $role, string $label, ?string $description = null, array $permissions = []): Role
    {
        abort_unless(app(RoleManagementPolicy::class)->canTouch($actor, $role), 403);

        $template = $role->getAttribute('template');
        $isTemplate = is_string($template) && $template !== '';

        if (! $isTemplate) {
            $label = trim($label);

            if ($label === '') {
                throw ValidationException::withMessages([
                    'label' => __('The role label is required.'),
                ]);
            }
        }

        $normalizedPermissions = $this->validatePermissions($permissions);

        if (! app(RoleManagementPolicy::class)->withinActor($actor, $normalizedPermissions)) {
            throw ValidationException::withMessages([
                'permissions' => __('You can only grant permissions you hold.'),
            ]);
        }

        $cleanDescription = $description !== null && trim($description) !== '' ? trim($description) : null;

        return DB::transaction(function () use ($actor, $role, $isTemplate, $template, $label, $cleanDescription, $normalizedPermissions): Role {
            /** @var list<string> $beforePermissions */
            $beforePermissions = $role->permissions()->pluck('name')->sort()->values()->all();
            $before = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $beforePermissions,
            ];

            if (! $isTemplate) {
                $role->forceFill([
                    'label' => $label,
                    'description' => $cleanDescription,
                ])->save();
            }

            $role->syncPermissions($normalizedPermissions);

            if ($isTemplate && in_array($role->getAttribute('template_state'), [RoleTemplateState::Auto->value, RoleTemplateState::Edited->value], true)) {
                $definition = app(RoleTemplateRegistry::class)->get((string) $template);

                if ($definition !== null) {
                    $registered = array_keys(app(PermissionRegistry::class)->definitions());
                    $declared = array_values(array_intersect($definition['permissions'], $registered));
                    sort($declared);

                    $newState = $normalizedPermissions === $declared
                        ? RoleTemplateState::Auto->value
                        : RoleTemplateState::Edited->value;

                    if ($role->getAttribute('template_state') !== $newState) {
                        $role->forceFill(['template_state' => $newState])->save();
                    }
                }
            }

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
