<?php

namespace App\Actions\Roles;

use App\Actions\RecordAdministrativeActivity;
use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Models\SamModeCeiling;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DeleteRole
{
    /**
     * Delete a custom role that has no assigned users.
     */
    public function handle(User $actor, Role $role): void
    {
        abort_unless($actor->isRoot(), 403);
        abort_if((bool) $role->getAttribute('is_system') || RoleEnum::tryFrom($role->name) !== null, 403);

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => __('Cannot delete a role that is assigned to users.'),
            ]);
        }

        DB::transaction(function () use ($actor, $role): void {
            /** @var list<string> $beforePermissions */
            $beforePermissions = $role->permissions()->pluck('name')->sort()->values()->all();
            $before = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $beforePermissions,
            ];

            SamModeCeiling::query()->where('role', $role->name)->delete();

            app(RecordAdministrativeActivity::class)->handle(
                $actor,
                AdministrativeAction::RoleDeleted,
                $role,
                $before,
                [],
            );

            $template = $role->getAttribute('template');

            $role->delete();

            if (is_string($template) && $template !== '') {
                $now = now();
                DB::table('retired_role_templates')->updateOrInsert(
                    ['template' => $template],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}
