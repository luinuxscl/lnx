<?php

use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\RestoreRoleTemplate;
use App\Actions\Roles\UpdateRole;
use App\Actions\SyncPermissions;
use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Enums\RoleTemplateState;
use App\Livewire\Roles\Index as RolesIndex;
use App\Models\AdministrativeActivity;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use App\Support\Roles\AssignableRoles;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    app(PermissionRegistry::class)->register('demo', [
        'demo.view' => ['label' => 'View demo', 'group' => 'Demo'],
        'demo.create' => ['label' => 'Create demo', 'group' => 'Demo'],
        'demo.export' => ['label' => 'Export demo', 'group' => 'Demo'],
    ]);

    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.seller' => [
            'label' => 'Demo Seller',
            'description' => 'Handles demo sales.',
            'permissions' => ['demo.view', 'demo.create'],
        ],
    ]);
});

it('creates a role with permissions, template, and auto state from a declared template', function () {
    $summary = app(SyncPermissions::class)->handle();

    $role = Role::findByName('demo.seller');

    expect($summary['templates_created'])->toBe(1)
        ->and($summary['templates_updated'])->toBe(0)
        ->and($role->getAttribute('label'))->toBe('Demo Seller')
        ->and($role->getAttribute('description'))->toBe('Handles demo sales.')
        ->and((bool) $role->getAttribute('is_system'))->toBeFalse()
        ->and($role->getAttribute('template'))->toBe('demo.seller')
        ->and($role->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value)
        ->and($role->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.create', 'demo.view']);

    $activity = AdministrativeActivity::query()
        ->where('action', AdministrativeAction::RoleCreated)
        ->where('resource_id', $role->id)
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->actor_id)->toBeNull()
        ->and($activity->changes)->toBe([
            'label' => ['old' => null, 'new' => 'Demo Seller'],
            'description' => ['old' => null, 'new' => 'Handles demo sales.'],
            'permissions' => ['old' => null, 'new' => ['demo.create', 'demo.view']],
        ]);
});

it('is idempotent on repeated syncs and records no new activity', function () {
    app(SyncPermissions::class)->handle();

    $countBefore = AdministrativeActivity::query()->count();

    $summary = app(SyncPermissions::class)->handle();

    expect($summary['templates_created'])->toBe(0)
        ->and($summary['templates_updated'])->toBe(0)
        ->and($summary['templates_edited'])->toBe([])
        ->and($summary['templates_conflicts'])->toBe([])
        ->and($summary['templates_detached'])->toBe([])
        ->and(AdministrativeActivity::query()->count())->toBe($countBefore);
});

it('grants added permissions and revokes removed permissions on an auto template', function () {
    app(SyncPermissions::class)->handle();

    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.seller' => [
            'label' => 'Demo Seller',
            'description' => 'Handles demo sales.',
            'permissions' => ['demo.view', 'demo.export'],
        ],
    ]);

    $summary = app(SyncPermissions::class)->handle();

    $role = Role::findByName('demo.seller');

    expect($summary['templates_updated'])->toBe(1)
        ->and($role->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.export', 'demo.view']);
});

it('marks a template as edited when UpdateRole changes permissions, preserves labels, and reports diff on sync', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');

    app(UpdateRole::class)->handle($root, $role, 'Changed Label', 'Changed Desc', ['demo.view', 'demo.export']);

    $role->refresh();

    expect($role->getAttribute('template_state'))->toBe(RoleTemplateState::Edited->value)
        ->and($role->getAttribute('label'))->toBe('Demo Seller')
        ->and($role->getAttribute('description'))->toBe('Handles demo sales.')
        ->and($role->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.export', 'demo.view']);

    $summary = app(SyncPermissions::class)->handle();

    expect($summary['templates_updated'])->toBe(0)
        ->and($summary['templates_edited'])->toBe([
            'demo.seller' => [
                'missing' => ['demo.create'],
                'extra' => ['demo.export'],
            ],
        ])
        ->and($role->refresh()->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.export', 'demo.view']);
});

it('returns template_state to auto when UpdateRole restores permissions to the declared list', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');

    app(UpdateRole::class)->handle($root, $role, 'Demo Seller', 'Handles demo sales.', ['demo.view']);
    expect($role->refresh()->getAttribute('template_state'))->toBe(RoleTemplateState::Edited->value);

    app(UpdateRole::class)->handle($root, $role, 'Demo Seller', 'Handles demo sales.', ['demo.view', 'demo.create']);
    expect($role->refresh()->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value);
});

it('retires a template role on DeleteRole and does not recreate it on sync', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');

    app(DeleteRole::class)->handle($root, $role);

    expect(Role::query()->where('name', 'demo.seller')->exists())->toBeFalse()
        ->and(DB::table('retired_role_templates')->where('template', 'demo.seller')->exists())->toBeTrue();

    $summary = app(SyncPermissions::class)->handle();

    expect($summary['templates_created'])->toBe(0)
        ->and(Role::query()->where('name', 'demo.seller')->exists())->toBeFalse();
});

it('restores both retired and edited templates via RestoreRoleTemplate', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');
    app(UpdateRole::class)->handle($root, $role, 'Demo Seller', 'Handles demo sales.', ['demo.view']);
    expect($role->refresh()->getAttribute('template_state'))->toBe(RoleTemplateState::Edited->value);

    $restoredEdited = app(RestoreRoleTemplate::class)->handle($root, 'demo.seller');

    expect($restoredEdited->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value)
        ->and($restoredEdited->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.create', 'demo.view']);

    app(DeleteRole::class)->handle($root, $restoredEdited);
    expect(DB::table('retired_role_templates')->where('template', 'demo.seller')->exists())->toBeTrue();

    $restoredRetired = app(RestoreRoleTemplate::class)->handle($root, 'demo.seller');

    expect($restoredRetired->getAttribute('template'))->toBe('demo.seller')
        ->and($restoredRetired->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value)
        ->and($restoredRetired->permissions()->pluck('name')->sort()->values()->all())->toBe(['demo.create', 'demo.view'])
        ->and(DB::table('retired_role_templates')->where('template', 'demo.seller')->exists())->toBeFalse()
        ->and(AdministrativeActivity::query()->where('action', AdministrativeAction::RoleRestored)->count())->toBe(2);
});

it('restores a template only for a user who may manage roles', function () {
    app(SyncPermissions::class)->handle();

    $plain = User::factory()->create();

    expect(fn () => app(RestoreRoleTemplate::class)->handle($plain, 'demo.seller'))
        ->toThrow(HttpException::class);

    // Admin receives every declared permission, so it may restore.
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $restored = app(RestoreRoleTemplate::class)->handle($admin, 'demo.seller');
    expect($restored->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value);
});

it('skips undeclared permissions in a template and reports them in templates_unknown_permissions', function () {
    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.seller' => [
            'label' => 'Demo Seller',
            'description' => null,
            'permissions' => ['demo.view', 'other.missing'],
        ],
    ]);

    $summary = app(SyncPermissions::class)->handle();

    $role = Role::findByName('demo.seller');

    expect($summary['templates_unknown_permissions'])->toBe([
        'demo.seller' => ['other.missing'],
    ])
        ->and($role->permissions()->pluck('name')->all())->toBe(['demo.view']);
});

it('reports a conflict and leaves an existing non-template role untouched', function () {
    Permission::findOrCreate('demo.export');

    $custom = Role::query()->create([
        'name' => 'demo.seller',
        'guard_name' => 'web',
        'is_system' => false,
        'label' => 'Custom Seller',
        'description' => 'Manual role',
    ]);
    $custom->givePermissionTo('demo.export');

    $summary = app(SyncPermissions::class)->handle();

    $custom->refresh();

    expect($summary['templates_conflicts'])->toBe(['demo.seller'])
        ->and($summary['templates_created'])->toBe(0)
        ->and($custom->getAttribute('label'))->toBe('Custom Seller')
        ->and($custom->getAttribute('template'))->toBeNull()
        ->and($custom->permissions()->pluck('name')->all())->toBe(['demo.export']);
});

it('detaches a role when its template is no longer registered', function () {
    app(SyncPermissions::class)->handle();

    Role::query()->create([
        'name' => 'demo.legacy',
        'guard_name' => 'web',
        'is_system' => false,
        'label' => 'Legacy',
        'template' => 'demo.legacy',
        'template_state' => RoleTemplateState::Auto->value,
    ]);

    $summary = app(SyncPermissions::class)->handle();

    $legacy = Role::findByName('demo.legacy');

    expect($summary['templates_detached'])->toBe(['demo.legacy'])
        ->and($legacy->getAttribute('template'))->toBeNull()
        ->and($legacy->getAttribute('template_state'))->toBeNull();
});

it('rejects unprefixed keys and root or admin keys in RoleTemplateRegistry', function () {
    $registry = new RoleTemplateRegistry;

    expect(fn () => $registry->register('demo', [
        'seller' => ['label' => 'Seller', 'permissions' => ['demo.view']],
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn () => $registry->register('demo', [
        'root' => ['label' => 'Root', 'permissions' => ['demo.view']],
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn () => $registry->register('demo', [
        'admin' => ['label' => 'Admin', 'permissions' => ['demo.view']],
    ]))->toThrow(InvalidArgumentException::class);
});

it('prints a warning from permissions:sync when a template role is edited', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');
    app(UpdateRole::class)->handle($root, $role, 'Demo Seller', 'Handles demo sales.', ['demo.view', 'demo.export']);

    $this->artisan('permissions:sync')
        ->expectsOutputToContain('Role templates: 0 created, 0 updated.')
        ->expectsOutputToContain('Edited role template [demo.seller] skipped (missing: demo.create; extra: demo.export).')
        ->assertSuccessful();
});

it('allows root to see and restore a retired template in the /admin/roles Livewire component', function () {
    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');
    app(DeleteRole::class)->handle($root, $role);

    Livewire::actingAs($root)
        ->test(RolesIndex::class)
        ->assertSee('Demo Seller')
        ->assertSee('demo.seller')
        ->call('restoreTemplate', 'demo.seller')
        ->assertHasNoErrors();

    expect(Role::query()->where('name', 'demo.seller')->exists())->toBeTrue()
        ->and(DB::table('retired_role_templates')->where('template', 'demo.seller')->exists())->toBeFalse();
});

it('keeps template_state as auto when saving a template that declares an unknown permission with its known permissions', function () {
    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.seller' => [
            'label' => 'Demo Seller',
            'description' => 'Handles demo sales.',
            'permissions' => ['demo.view', 'other.missing'],
        ],
    ]);

    app(SyncPermissions::class)->handle();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = Role::findByName('demo.seller');

    app(UpdateRole::class)->handle($root, $role, 'Demo Seller', 'Handles demo sales.', ['demo.view']);

    expect($role->refresh()->getAttribute('template_state'))->toBe(RoleTemplateState::Auto->value);
});

it('translates template role labels in AssignableRoles::label', function () {
    app()->setLocale('es');
    app('translator')->addLines(['*.Demo seller key' => 'Vendedor demo'], 'es');

    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.seller' => [
            'label' => 'Demo seller key',
            'description' => null,
            'permissions' => ['demo.view'],
        ],
    ]);

    app(SyncPermissions::class)->handle();

    $role = Role::findByName('demo.seller');
    $assignableRoles = app(AssignableRoles::class);

    expect($assignableRoles->label($role))->toBe('Vendedor demo')
        ->and($assignableRoles->label('demo.seller'))->toBe('Vendedor demo');
});
