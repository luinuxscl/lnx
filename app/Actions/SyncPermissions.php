<?php

namespace App\Actions;

use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Enums\RoleTemplateState;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Materializes the permissions and role templates declared by packages into the database.
 *
 * Each registered permission is created idempotently with `findOrCreate` and
 * granted to the `admin` role by default (root bypasses every gate). Role
 * templates are materialized according to their state (`auto`, `edited`, or
 * `retired`). Running it twice is a no-op.
 */
class SyncPermissions
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly RoleTemplateRegistry $templates,
        private readonly RecordAdministrativeActivity $activity,
    ) {}

    /**
     * @return array{
     *     created: int,
     *     granted: int,
     *     orphaned: list<string>,
     *     pruned: int,
     *     templates_created: int,
     *     templates_updated: int,
     *     templates_edited: array<string, array{missing: list<string>, extra: list<string>}>,
     *     templates_conflicts: list<string>,
     *     templates_unknown_permissions: array<string, list<string>>,
     *     templates_detached: list<string>,
     * }
     */
    public function handle(bool $prune = false): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = $this->registry->all();
        $created = 0;
        $granted = 0;

        if ($names !== []) {
            $existing = Permission::query()->whereIn('name', $names)->pluck('name')->all();

            foreach ($names as $name) {
                if (! in_array($name, $existing, true)) {
                    Permission::findOrCreate($name);
                    $created++;
                }
            }

            // The seeder runs inside WithoutModelEvents, so creating the permissions
            // above did not fire Spatie's saved-event cache flush; the cached
            // collection predates them and givePermissionTo would not find them.
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $admin = Role::findByName(RoleEnum::Admin->value);
            $alreadyGranted = $admin->permissions()->pluck('name')->all();

            $admin->givePermissionTo($names);

            $granted = count(array_diff($names, $alreadyGranted));
        }

        /** @var list<string> $orphaned */
        $orphaned = Permission::query()
            ->where('guard_name', 'web')
            ->when($names !== [], fn ($query) => $query->whereNotIn('name', $names))
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $pruned = 0;

        if ($prune && $orphaned !== []) {
            foreach (Permission::query()->where('guard_name', 'web')->whereIn('name', $orphaned)->get() as $permission) {
                $permission->delete();
                $pruned++;
            }
        }

        $templateSummary = $this->syncTemplates();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [
            'created' => $created,
            'granted' => $granted,
            'orphaned' => $orphaned,
            'pruned' => $pruned,
            ...$templateSummary,
        ];
    }

    /**
     * @return array{
     *     templates_created: int,
     *     templates_updated: int,
     *     templates_edited: array<string, array{missing: list<string>, extra: list<string>}>,
     *     templates_conflicts: list<string>,
     *     templates_unknown_permissions: array<string, list<string>>,
     *     templates_detached: list<string>,
     * }
     */
    private function syncTemplates(): array
    {
        $definitions = $this->templates->all();
        $retired = DB::table('retired_role_templates')->pluck('template')->all();
        $guardName = config('auth.defaults.guard', 'web');

        /** @var list<string> $existingPermissions */
        $existingPermissions = Permission::query()
            ->where('guard_name', $guardName)
            ->pluck('name')
            ->all();

        $templatesCreated = 0;
        $templatesUpdated = 0;
        $templatesEdited = [];
        $templatesConflicts = [];
        $templatesUnknownPermissions = [];
        $templatesDetached = [];

        foreach ($definitions as $key => $definition) {
            if (in_array($key, $retired, true)) {
                continue;
            }

            /** @var list<string> $declaredPermissions */
            $declaredPermissions = $definition['permissions'];
            sort($declaredPermissions);

            /** @var list<string> $knownPermissions */
            $knownPermissions = array_values(array_intersect($declaredPermissions, $existingPermissions));

            /** @var list<string> $unknownPermissions */
            $unknownPermissions = array_values(array_diff($declaredPermissions, $existingPermissions));

            if ($unknownPermissions !== []) {
                $templatesUnknownPermissions[$key] = $unknownPermissions;
            }

            $role = Role::query()
                ->where('guard_name', $guardName)
                ->where('name', $key)
                ->first();

            if (! $role instanceof Role) {
                $role = Role::query()->create([
                    'name' => $key,
                    'guard_name' => $guardName,
                    'is_system' => false,
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'template' => $key,
                    'template_state' => RoleTemplateState::Auto->value,
                ]);

                if ($knownPermissions !== []) {
                    $role->syncPermissions($knownPermissions);
                }

                $this->activity->handle(
                    null,
                    AdministrativeAction::RoleCreated,
                    $role,
                    [],
                    [
                        'label' => $role->getAttribute('label'),
                        'description' => $role->getAttribute('description'),
                        'permissions' => $knownPermissions,
                    ],
                );

                $templatesCreated++;

                continue;
            }

            if ((bool) $role->getAttribute('is_system') || $role->getAttribute('template') !== $key) {
                $templatesConflicts[] = $key;

                continue;
            }

            /** @var list<string> $currentPermissions */
            $currentPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

            if ($role->getAttribute('template_state') === RoleTemplateState::Edited->value) {
                /** @var list<string> $missing */
                $missing = array_values(array_diff($knownPermissions, $currentPermissions));
                /** @var list<string> $extra */
                $extra = array_values(array_diff($currentPermissions, $knownPermissions));

                if ($missing !== [] || $extra !== []) {
                    $templatesEdited[$key] = [
                        'missing' => $missing,
                        'extra' => $extra,
                    ];
                }

                continue;
            }

            $beforeLabel = $role->getAttribute('label');
            $beforeDescription = $role->getAttribute('description');
            $labelsChanged = $beforeLabel !== $definition['label'] || $beforeDescription !== $definition['description'];
            $permissionsChanged = $currentPermissions !== $knownPermissions;

            if (! $labelsChanged && ! $permissionsChanged) {
                continue;
            }

            $before = [
                'label' => $beforeLabel,
                'description' => $beforeDescription,
                'permissions' => $currentPermissions,
            ];

            if ($labelsChanged) {
                $role->forceFill([
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                ])->save();
            }

            if ($permissionsChanged) {
                $role->syncPermissions($knownPermissions);
            }

            $after = [
                'label' => $role->getAttribute('label'),
                'description' => $role->getAttribute('description'),
                'permissions' => $knownPermissions,
            ];

            $this->activity->handle(
                null,
                AdministrativeAction::RoleUpdated,
                $role,
                $before,
                $after,
            );

            $templatesUpdated++;
        }

        $declaredKeys = array_keys($definitions);

        $staleRoles = Role::query()
            ->where('guard_name', $guardName)
            ->whereNotNull('template')
            ->when($declaredKeys !== [], fn ($query) => $query->whereNotIn('template', $declaredKeys))
            ->orderBy('name')
            ->get();

        foreach ($staleRoles as $staleRole) {
            /** @var list<string> $permissions */
            $permissions = $staleRole->permissions()->pluck('name')->sort()->values()->all();
            $before = [
                'label' => $staleRole->getAttribute('label'),
                'description' => $staleRole->getAttribute('description'),
                'permissions' => $permissions,
                'template' => $staleRole->getAttribute('template'),
                'template_state' => $staleRole->getAttribute('template_state'),
            ];

            $staleRole->forceFill([
                'template' => null,
                'template_state' => null,
            ])->save();

            $after = [
                'label' => $staleRole->getAttribute('label'),
                'description' => $staleRole->getAttribute('description'),
                'permissions' => $permissions,
                'template' => null,
                'template_state' => null,
            ];

            $this->activity->handle(
                null,
                AdministrativeAction::RoleUpdated,
                $staleRole,
                $before,
                $after,
            );

            $templatesDetached[] = $staleRole->name;
        }

        return [
            'templates_created' => $templatesCreated,
            'templates_updated' => $templatesUpdated,
            'templates_edited' => $templatesEdited,
            'templates_conflicts' => $templatesConflicts,
            'templates_unknown_permissions' => $templatesUnknownPermissions,
            'templates_detached' => $templatesDetached,
        ];
    }
}
