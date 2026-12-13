<?php

use App\Actions\AcceptUserInvitation;
use App\Actions\CreateVerifiedUser;
use App\Actions\IssueUserInvitation;
use App\Actions\Roles\CreateRole;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\UpdateRole;
use App\Actions\SearchUsers;
use App\Actions\SyncPermissions;
use App\Enums\AdministrativeAction;
use App\Enums\Role as RoleEnum;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Users\Edit as UsersEdit;
use App\Models\AdministrativeActivity;
use App\Models\SamModeCeiling;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Roles\AssignableRoles;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Luinuxscl\LnxSam\SamMode;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    app(PermissionRegistry::class)->register('crm', [
        'crm.view_contact' => [
            'label' => 'View contacts',
            'description' => 'Read contact records.',
            'group' => 'CRM',
        ],
        'crm.view_all' => [
            'label' => 'View all contacts',
            'group' => 'CRM',
        ],
    ]);

    $this->seed(RolePermissionSeeder::class);
});

it('marks root and admin as system roles on seed', function () {
    $root = Role::findByName(RoleEnum::Root->value);
    $admin = Role::findByName(RoleEnum::Admin->value);

    expect((bool) $root->is_system)->toBeTrue()
        ->and((bool) $admin->is_system)->toBeTrue();
});

it('allows root to create a custom role and records RoleCreated activity', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = app(CreateRole::class)->handle($root, 'Ventas', 'Equipo comercial', ['crm.view_contact']);

    expect($role->name)->toBe('ventas')
        ->and($role->label)->toBe('Ventas')
        ->and($role->description)->toBe('Equipo comercial')
        ->and((bool) $role->is_system)->toBeFalse()
        ->and($role->permissions->pluck('name')->all())->toBe(['crm.view_contact']);

    $activity = AdministrativeActivity::query()
        ->where('action', AdministrativeAction::RoleCreated)
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->resource_type)->toBe('role')
        ->and($activity->resource_id)->toBe($role->id)
        ->and($activity->changes)->toBe([
            'label' => ['old' => null, 'new' => 'Ventas'],
            'description' => ['old' => null, 'new' => 'Equipo comercial'],
            'permissions' => ['old' => null, 'new' => ['crm.view_contact']],
        ]);
});

it('allows root to manage custom roles via the Livewire component', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    Livewire::actingAs($root)
        ->test(RolesIndex::class)
        ->call('openCreate')
        ->set('label', 'Cobranza')
        ->set('description', 'Acceso de cobros')
        ->set('selectedPermissions', ['crm.view_contact'])
        ->call('save')
        ->assertHasNoErrors();

    $role = Role::findByName('cobranza');
    expect($role->label)->toBe('Cobranza')
        ->and($role->permissions->pluck('name')->all())->toBe(['crm.view_contact']);
});

it('allows admin, which holds lnx.manage_roles, to manage custom roles but not system roles', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $custom = app(CreateRole::class)->handle($root, 'Ventas', null, ['crm.view_contact']);

    // Admin receives every declared permission via permissions:sync, so it passes
    // the route middleware and may manage custom roles within its own permissions.
    $this->actingAs($admin)
        ->get(route('admin.roles.index'))
        ->assertOk();

    Livewire::actingAs($admin)
        ->test(RolesIndex::class)
        ->assertOk()
        ->assertSee('Ventas');

    $granted = app(CreateRole::class)->handle($admin, 'Otro', null, ['crm.view_contact']);
    expect($granted->permissions->pluck('name')->all())->toBe(['crm.view_contact']);

    app(UpdateRole::class)->handle($admin, $custom, 'Ventas 2', null, ['crm.view_contact']);
    expect($custom->refresh()->label)->toBe('Ventas 2');

    app(DeleteRole::class)->handle($admin, $granted);
    expect(Role::query()->where('name', 'otro')->exists())->toBeFalse();

    $rootRole = Role::findByName(RoleEnum::Root->value);
    $adminRole = Role::findByName(RoleEnum::Admin->value);

    expect(fn () => app(UpdateRole::class)->handle($admin, $rootRole, 'Root 2', null, []))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($admin, $adminRole))
        ->toThrow(HttpException::class);
});

it('prevents editing or deleting system roles and rejects reserved names or undeclared permissions', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $rootRole = Role::findByName(RoleEnum::Root->value);
    $adminRole = Role::findByName(RoleEnum::Admin->value);

    expect(fn () => app(UpdateRole::class)->handle($root, $rootRole, 'Root 2', null, []))
        ->toThrow(HttpException::class);

    expect(fn () => app(UpdateRole::class)->handle($root, $adminRole, 'Admin 2', null, []))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($root, $rootRole))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($root, $adminRole))
        ->toThrow(HttpException::class);

    expect(fn () => app(CreateRole::class)->handle($root, 'Root', null, []))
        ->toThrow(ValidationException::class);

    expect(fn () => app(CreateRole::class)->handle($root, 'Admin', null, []))
        ->toThrow(ValidationException::class);

    expect(fn () => app(CreateRole::class)->handle($root, 'Soporte', null, ['crm.nonexistent']))
        ->toThrow(ValidationException::class);
});

it('blocks deleting a role with assigned users and deletes SamModeCeiling when empty', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = app(CreateRole::class)->handle($root, 'Ventas', null, ['crm.view_contact']);
    SamModeCeiling::create(['role' => $role->name, 'mode' => SamMode::Draft]);

    $user = User::factory()->create();
    $user->assignRole($role->name);

    expect(fn () => app(DeleteRole::class)->handle($root, $role))
        ->toThrow(ValidationException::class);

    expect(Role::query()->where('name', $role->name)->exists())->toBeTrue()
        ->and(SamModeCeiling::query()->where('role', $role->name)->exists())->toBeTrue();

    $user->syncRoles([]);

    app(DeleteRole::class)->handle($root, $role);

    expect(Role::query()->where('name', $role->name)->exists())->toBeFalse()
        ->and(SamModeCeiling::query()->where('role', $role->name)->exists())->toBeFalse();
});

it('enforces AssignableRoles subset rules on root, custom role actors, Users/Edit, IssueUserInvitation, and CreateVerifiedUser', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $roleX = app(CreateRole::class)->handle($root, 'Vendedor', null, ['crm.view_contact']);
    $roleY = app(CreateRole::class)->handle($root, 'Supervisor', null, ['crm.view_contact', 'crm.view_all']);

    $assignable = app(AssignableRoles::class);

    $rootAssignable = $assignable->for($root)->pluck('name')->all();
    expect($rootAssignable)->toContain(RoleEnum::Admin->value, 'vendedor', 'supervisor')
        ->not->toContain(RoleEnum::Root->value);

    $actorX = User::factory()->create();
    $actorX->assignRole($roleX->name);

    expect($assignable->allows($actorX, $roleX->name))->toBeTrue()
        ->and($assignable->allows($actorX, null))->toBeTrue()
        ->and($assignable->allows($actorX, $roleY->name))->toBeFalse()
        ->and($assignable->allows($actorX, RoleEnum::Admin->value))->toBeFalse()
        ->and($assignable->allows($actorX, RoleEnum::Root->value))->toBeFalse();

    $target = User::factory()->create();

    // Admin lacks a declared permission (not synced yet), so it cannot grant a role that carries it.
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    app(PermissionRegistry::class)->register('extra', ['extra.secret']);
    Permission::findOrCreate('extra.secret');
    $roleSecret = app(CreateRole::class)->handle($root, 'Secreto', null, ['extra.secret']);

    Livewire::actingAs($admin)
        ->test(UsersEdit::class, ['user' => $target])
        ->set('role', $roleSecret->name)
        ->call('save')
        ->assertHasErrors(['role']);

    expect(fn () => app(IssueUserInvitation::class)->create($admin, 'nuevo@example.com', $roleSecret->name, 'es'))
        ->toThrow(ValidationException::class);

    expect(fn () => app(IssueUserInvitation::class)->create($root, 'root2@example.com', RoleEnum::Root->value, 'es'))
        ->toThrow(ValidationException::class);

    // CreateVerifiedUser server validation
    expect(fn () => app(CreateVerifiedUser::class)->handle($root, 'Root Two', 'root2@example.com', 'Password123!', RoleEnum::Root->value))
        ->toThrow(ValidationException::class);
});

it('allows custom role invitations to be accepted and exported with custom label', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = app(CreateRole::class)->handle($root, 'Ventas', null, ['crm.view_contact']);

    app(IssueUserInvitation::class)->create($root, 'vendedor@example.com', $role->name, 'es');
    $invitation = UserInvitation::query()->where('email', 'vendedor@example.com')->firstOrFail();

    // Simulate token by creating directly or testing AcceptUserInvitation with known token
    $token = 'test-token-123456';
    $invitation->forceFill(['token_hash' => hash('sha256', $token)])->save();

    $user = app(AcceptUserInvitation::class)->handle($invitation, $token, 'Ana Ventas', 'Password123!');

    expect($user->roleName())->toBe('ventas')
        ->and($user->can('crm.view_contact'))->toBeTrue()
        ->and($user->can('crm.view_all'))->toBeFalse();

    $searchResults = app(SearchUsers::class)->handle(role: 'ventas');
    expect($searchResults->total())->toBe(1)
        ->and($searchResults->items()[0]->id)->toBe($user->id);
});

it('checks permissions for a custom role and immediately revokes them on UpdateRole without re-login', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = app(CreateRole::class)->handle($root, 'Ventas', null, ['crm.view_contact']);

    $user = User::factory()->create();
    $user->assignRole($role->name);

    expect($user->can('crm.view_contact'))->toBeTrue()
        ->and($user->can('crm.view_all'))->toBeFalse();

    app(UpdateRole::class)->handle($root, $role, 'Ventas', null, []);

    expect($user->fresh()->can('crm.view_contact'))->toBeFalse();
});

it('does not alter custom role permissions when permissions:sync runs again', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $role = app(CreateRole::class)->handle($root, 'Ventas', null, ['crm.view_contact']);

    app(PermissionRegistry::class)->register('crm', ['crm.export']);
    app(SyncPermissions::class)->handle();

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['crm.view_contact']);
});

it('forbids an actor from editing a user whose role has permissions the actor lacks', function () {
    $this->seed(RolePermissionSeeder::class);

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    app(PermissionRegistry::class)->register('extra', ['extra.secret']);
    Permission::findOrCreate('extra.secret');
    $roleSecret = app(CreateRole::class)->handle($root, 'Secreto', null, ['extra.secret']);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $target = User::factory()->create(['name' => 'Old Name']);
    $target->assignRole($roleSecret->name);

    $this->actingAs($admin)
        ->get(route('admin.users.edit', $target))
        ->assertForbidden();
});
