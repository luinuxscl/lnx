<?php

use App\Actions\Roles\CreateRole;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\RestoreRoleTemplate;
use App\Actions\Roles\UpdateRole;
use App\Enums\Role as RoleEnum;
use App\Livewire\Roles\Index as RolesIndex;
use App\Models\User;
use App\Support\Navigation\MenuResolver;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The delegated role manager used across this suite: a custom role holding
 * `lnx.manage_roles` plus `demo.a`, and a user assigned to it.
 */
function delegatedRoleManager(): User
{
    $role = Role::query()->firstOrCreate(
        ['name' => 'gestor', 'guard_name' => 'web'],
        ['is_system' => false, 'label' => 'Gestor'],
    );
    $role->syncPermissions(['lnx.manage_roles', 'demo.a']);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

beforeEach(function () {
    app()->setLocale('en');

    $this->seed(RolePermissionSeeder::class);

    app(PermissionRegistry::class)->register('demo', [
        'demo.a' => ['label' => 'Demo A', 'group' => 'Demo'],
        'demo.b' => ['label' => 'Demo B', 'group' => 'Demo'],
        'demo.c' => ['label' => 'Demo C', 'group' => 'Demo'],
    ]);

    $this->artisan('permissions:sync')->assertSuccessful();
});

it('lets a role manager enter /admin/roles, forbids users without the permission, and lets root in', function () {
    $manager = delegatedRoleManager();

    $this->actingAs($manager)
        ->get(route('admin.roles.index'))
        ->assertOk();

    $plain = User::factory()->create();

    $this->actingAs($plain)
        ->get(route('admin.roles.index'))
        ->assertForbidden();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    $this->actingAs($root)
        ->get(route('admin.roles.index'))
        ->assertOk();
});

it('lets the role manager create a role with permissions it holds', function () {
    $manager = delegatedRoleManager();

    $role = app(CreateRole::class)->handle($manager, 'Soporte demo', null, ['demo.a']);

    expect($role->permissions->pluck('name')->all())->toBe(['demo.a']);
});

it('rejects a role manager creating a role with permissions it lacks', function () {
    $manager = delegatedRoleManager();

    try {
        app(CreateRole::class)->handle($manager, 'Privilegiado', null, ['demo.b']);
        $this->fail('Expected ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('permissions')
            ->and($exception->errors()['permissions'][0])->toBe('You can only grant permissions you hold.');
    }

    expect(Role::query()->where('name', 'privilegiado')->exists())->toBeFalse();
});

it('lets the role manager edit a role it can touch and rejects adding permissions it lacks', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);
    $manager = delegatedRoleManager();

    $role = app(CreateRole::class)->handle($root, 'Soporte demo', null, ['demo.a']);

    app(UpdateRole::class)->handle($manager, $role, 'Soporte demo 2', 'Descripción', ['demo.a']);
    expect($role->refresh()->label)->toBe('Soporte demo 2');

    expect(fn () => app(UpdateRole::class)->handle($manager, $role, 'Soporte demo 2', 'Descripción', ['demo.a', 'demo.b']))
        ->toThrow(ValidationException::class);

    expect($role->refresh()->permissions->pluck('name')->all())->toBe(['demo.a']);
});

it('forbids the role manager from editing or deleting a role that outranks it', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);
    $manager = delegatedRoleManager();

    $role = app(CreateRole::class)->handle($root, 'Poderoso', null, ['demo.c']);

    expect(fn () => app(UpdateRole::class)->handle($manager, $role, 'Poderoso 2', null, ['demo.c']))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($manager, $role))
        ->toThrow(HttpException::class);

    expect(Role::query()->where('name', 'poderoso')->exists())->toBeTrue();
});

it('forbids the role manager from editing or deleting its own role', function () {
    $manager = delegatedRoleManager();

    $role = Role::findByName('gestor');

    expect(fn () => app(UpdateRole::class)->handle($manager, $role, 'Gestor 2', null, ['demo.a', 'demo.b']))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($manager, $role))
        ->toThrow(HttpException::class);
});

it('forbids the role manager from editing or deleting system roles', function () {
    $manager = delegatedRoleManager();

    $rootRole = Role::findByName(RoleEnum::Root->value);
    $adminRole = Role::findByName(RoleEnum::Admin->value);

    expect(fn () => app(UpdateRole::class)->handle($manager, $rootRole, 'Root 2', null, []))
        ->toThrow(HttpException::class);

    expect(fn () => app(UpdateRole::class)->handle($manager, $adminRole, 'Admin 2', null, []))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($manager, $rootRole))
        ->toThrow(HttpException::class);

    expect(fn () => app(DeleteRole::class)->handle($manager, $adminRole))
        ->toThrow(HttpException::class);
});

it('lets root restore a retired template whose permissions the role manager lacks', function () {
    app(RoleTemplateRegistry::class)->register('demo', [
        'demo.delegated' => [
            'label' => 'Demo Delegated',
            'description' => null,
            'permissions' => ['demo.b'],
        ],
    ]);

    $this->artisan('permissions:sync')->assertSuccessful();

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);
    $manager = delegatedRoleManager();

    app(DeleteRole::class)->handle($root, Role::findByName('demo.delegated'));
    expect(Role::query()->where('name', 'demo.delegated')->exists())->toBeFalse();

    expect(fn () => app(RestoreRoleTemplate::class)->handle($manager, 'demo.delegated'))
        ->toThrow(HttpException::class);

    $restored = app(RestoreRoleTemplate::class)->handle($root, 'demo.delegated');

    expect($restored->getAttribute('template_state'))->toBe('auto')
        ->and($restored->permissions->pluck('name')->all())->toBe(['demo.b']);
});

it('hides the edit and delete buttons from the role manager for roles that outrank it', function () {
    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);
    $manager = delegatedRoleManager();

    $touchable = app(CreateRole::class)->handle($root, 'Alcanzable', null, ['demo.a']);
    $outranking = app(CreateRole::class)->handle($root, 'Poderoso', null, ['demo.c']);

    Livewire::actingAs($manager)
        ->test(RolesIndex::class)
        ->assertOk()
        ->assertSee('Alcanzable')
        ->assertSeeHtml('wire:click="openEdit('.$touchable->id.')"')
        ->assertDontSeeHtml('wire:click="openEdit('.$outranking->id.')"')
        ->assertDontSeeHtml('wire:click="delete('.$outranking->id.')"');

    Livewire::actingAs($root)
        ->test(RolesIndex::class)
        ->assertOk()
        ->assertSeeHtml('wire:click="openEdit('.$outranking->id.')"')
        ->assertSeeHtml('wire:click="delete('.$outranking->id.')"');
});

it('disables permission checkboxes the role manager does not hold and leaves them enabled for root', function () {
    $manager = delegatedRoleManager();

    // The manager holds demo.a and lnx.manage_roles only; the rest are disabled.
    Livewire::actingAs($manager)
        ->test(RolesIndex::class)
        ->assertOk()
        ->assertSeeHtml('value="demo.a"   data-flux-control')
        ->assertDontSeeHtml('value="demo.a" disabled')
        ->assertSeeHtml('value="demo.b" disabled')
        ->assertSeeHtml('value="demo.c" disabled');

    $root = User::factory()->create();
    $root->assignRole(RoleEnum::Root->value);

    Livewire::actingAs($root)
        ->test(RolesIndex::class)
        ->assertOk()
        ->assertDontSeeHtml('value="demo.b" disabled');
});

it('rejects the Livewire save action with a permission the role manager lacks', function () {
    $manager = delegatedRoleManager();

    Livewire::actingAs($manager)
        ->test(RolesIndex::class)
        ->call('openCreate')
        ->set('label', 'Privilegiado')
        ->set('selectedPermissions', ['demo.b'])
        ->call('save')
        ->assertHasErrors(['permissions']);

    expect(Role::query()->where('name', 'privilegiado')->exists())->toBeFalse();

    Livewire::actingAs($manager)
        ->test(RolesIndex::class)
        ->call('openCreate')
        ->set('label', 'Alcanzable')
        ->set('selectedPermissions', ['demo.a'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Role::query()->where('name', 'alcanzable')->exists())->toBeTrue();
});

it('lets admin, which receives every declared permission, manage custom roles', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $role = app(CreateRole::class)->handle($admin, 'Equipo demo', null, ['demo.a', 'demo.b']);
    expect($role->permissions->pluck('name')->all())->toBe(['demo.a', 'demo.b']);

    app(UpdateRole::class)->handle($admin, $role, 'Equipo demo 2', null, ['demo.a']);
    expect($role->refresh()->permissions->pluck('name')->all())->toBe(['demo.a']);

    app(DeleteRole::class)->handle($admin, $role);
    expect(Role::query()->where('name', 'equipo-demo')->exists())->toBeFalse();
});

it('shows the Roles menu entry to the role manager and not to a user without the permission', function () {
    $this->seed(NavigationSeeder::class);
    $this->artisan('navigation:sync')->assertSuccessful();

    $manager = delegatedRoleManager();
    $managerLabels = collect(app(MenuResolver::class)->resolve($manager))
        ->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))
        ->all();

    expect($managerLabels)->toContain('Roles');

    $plain = User::factory()->create();
    $plainLabels = collect(app(MenuResolver::class)->resolve($plain))
        ->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))
        ->all();

    expect($plainLabels)->not->toContain('Roles');
});
