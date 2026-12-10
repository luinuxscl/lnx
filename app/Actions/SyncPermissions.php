<?php

namespace App\Actions;

use App\Enums\Role as RoleEnum;
use App\Support\Permissions\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Materializes the permissions declared by packages into the database.
 *
 * Each registered permission is created idempotently with `findOrCreate` and
 * granted to the `admin` role by default (root bypasses every gate). Running it
 * twice is a no-op.
 */
class SyncPermissions
{
    public function __construct(private readonly PermissionRegistry $registry) {}

    /**
     * @return array{created: int, granted: int, orphaned: list<string>, pruned: int}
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [
            'created' => $created,
            'granted' => $granted,
            'orphaned' => $orphaned,
            'pruned' => $pruned,
        ];
    }
}
