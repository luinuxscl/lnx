<?php

use App\Actions\SyncPermissions;
use App\Enums\Role;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

it('materializes the permissions declared by a package and grants them to admin', function () {
    app(PermissionRegistry::class)->register('demo', ['demo.view', 'demo.manage']);

    $this->seed(RolePermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    expect(Permission::whereIn('name', ['demo.view', 'demo.manage'])->count())->toBe(2)
        ->and($admin->hasPermissionTo('demo.view'))->toBeTrue()
        ->and($admin->hasPermissionTo('demo.manage'))->toBeTrue()
        ->and($admin->can('demo.view'))->toBeTrue();
});

it('denies a user who was not granted the package permission', function () {
    app(PermissionRegistry::class)->register('demo', ['demo.view', 'demo.manage']);

    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->create();

    expect($user->can('demo.view'))->toBeFalse()
        ->and($user->can('demo.manage'))->toBeFalse();
});

it('only allows the permissions explicitly granted to a user', function () {
    app(PermissionRegistry::class)->register('demo', ['demo.view', 'demo.manage']);

    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->create();
    $user->givePermissionTo('demo.view');

    expect($user->can('demo.view'))->toBeTrue()
        ->and($user->can('demo.manage'))->toBeFalse();
});

it('does not create a permission twice when seeding repeatedly', function () {
    app(PermissionRegistry::class)->register('demo', ['demo.view', 'demo.manage']);

    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    expect(Permission::whereIn('name', ['demo.view', 'demo.manage'])->count())->toBe(2);
});

it('reconciles package permissions through the permissions:sync command', function () {
    $this->seed(RolePermissionSeeder::class);

    app(PermissionRegistry::class)->register('demo', ['demo.view']);

    $this->artisan('permissions:sync')
        ->expectsOutput('Permissions: 1 created, 1 granted to admin.')
        ->assertSuccessful();

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    expect($admin->can('demo.view'))->toBeTrue();
});

it('rejects a permission that is not prefixed with the package source', function () {
    app(PermissionRegistry::class)->register('demo', ['view']);
})->throws(InvalidArgumentException::class);

it('grants permissions created without model events when the spatie cache is already loaded', function () {
    $this->seed(RolePermissionSeeder::class);

    app(PermissionRegistry::class)->register('demo', ['demo.cache_flush']);

    // Load the permission cache before the new permission exists, mirroring a
    // seeder run that has already touched permissions earlier in the process.
    app(PermissionRegistrar::class)->getPermissions();

    // The DatabaseSeeder wraps seeding in WithoutModelEvents, so the permission
    // created by the action never fires the events that refresh Spatie's cache.
    Model::withoutEvents(fn () => app(SyncPermissions::class)->handle());

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    expect($admin->hasPermissionTo('demo.cache_flush'))->toBeTrue()
        ->and($admin->can('demo.cache_flush'))->toBeTrue();
});

it('registers mixed string and metadata entries and derives default label and group', function () {
    $registry = new PermissionRegistry;

    $registry->register('crm', [
        'crm.view_all',
        'crm.view_contact' => [
            'label' => 'crm::permissions.view_contact',
            'description' => 'crm::permissions.view_contact_desc',
            'group' => 'crm::crm.menu.group',
        ],
    ]);

    expect($registry->all())->toBe(['crm.view_all', 'crm.view_contact'])
        ->and($registry->definitions())->toBe([
            'crm.view_all' => [
                'name' => 'crm.view_all',
                'source' => 'crm',
                'label' => 'crm.view_all',
                'description' => null,
                'group' => 'crm',
            ],
            'crm.view_contact' => [
                'name' => 'crm.view_contact',
                'source' => 'crm',
                'label' => 'crm::permissions.view_contact',
                'description' => 'crm::permissions.view_contact_desc',
                'group' => 'crm::crm.menu.group',
            ],
        ]);
});

it('rejects a metadata permission entry not prefixed with the package source', function () {
    $registry = new PermissionRegistry;

    $registry->register('crm', [
        'other.view_contact' => ['label' => 'View contact'],
    ]);
})->throws(InvalidArgumentException::class);
