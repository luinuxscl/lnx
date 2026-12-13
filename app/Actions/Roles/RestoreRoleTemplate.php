<?php

namespace App\Actions\Roles;

use App\Actions\RecordAdministrativeActivity;
use App\Enums\AdministrativeAction;
use App\Enums\RoleTemplateState;
use App\Models\User;
use App\Support\Permissions\RoleTemplateRegistry;
use App\Support\Roles\RoleManagementPolicy;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RestoreRoleTemplate
{
    /**
     * Restore a retired or edited role template to its declared definition.
     */
    public function handle(User $actor, string $template): Role
    {
        $policy = app(RoleManagementPolicy::class);

        abort_unless($policy->canManage($actor), 403);

        $definition = app(RoleTemplateRegistry::class)->get($template);
        abort_if($definition === null, 404);

        $guardName = config('auth.defaults.guard', 'web');

        /** @var list<string> $declaredPermissions */
        $declaredPermissions = $definition['permissions'];
        sort($declaredPermissions);

        /** @var list<string> $knownPermissions */
        $knownPermissions = Permission::query()
            ->where('guard_name', $guardName)
            ->whereIn('name', $declaredPermissions)
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        // Restoring grants the template's known permissions, so the actor must
        // hold them, and an edited template that still exists must also be a
        // role the actor is allowed to touch.
        abort_unless($policy->withinActor($actor, $knownPermissions), 403);

        $existing = Role::query()
            ->where('guard_name', $guardName)
            ->where('name', $template)
            ->first();

        if ($existing instanceof Role) {
            abort_unless($policy->canTouch($actor, $existing), 403);
        }

        return DB::transaction(function () use ($actor, $template, $definition, $guardName, $knownPermissions): Role {
            DB::table('retired_role_templates')->where('template', $template)->delete();

            $role = Role::query()
                ->where('guard_name', $guardName)
                ->where('name', $template)
                ->first();

            if (! $role instanceof Role) {
                $role = Role::query()->create([
                    'name' => $template,
                    'guard_name' => $guardName,
                    'is_system' => false,
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'template' => $template,
                    'template_state' => RoleTemplateState::Auto->value,
                ]);

                $before = [];
            } else {
                abort_if((bool) $role->getAttribute('is_system') || $role->getAttribute('template') !== $template, 409);

                /** @var list<string> $beforePermissions */
                $beforePermissions = $role->permissions()->pluck('name')->sort()->values()->all();
                $before = [
                    'label' => $role->getAttribute('label'),
                    'description' => $role->getAttribute('description'),
                    'permissions' => $beforePermissions,
                ];

                $role->forceFill([
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'template_state' => RoleTemplateState::Auto->value,
                ])->save();
            }

            $role->syncPermissions($knownPermissions);

            $after = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $knownPermissions,
            ];

            app(RecordAdministrativeActivity::class)->handle(
                $actor,
                AdministrativeAction::RoleRestored,
                $role,
                $before,
                $after,
            );

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->refresh();
        });
    }
}
