<?php

use App\Enums\NavigationAudience;
use App\Enums\NavigationItemType;
use App\Enums\NavigationRegion;
use App\Enums\NavigationSource;
use App\Enums\Role;
use App\Models\NavigationItem;
use App\Models\NavigationMenu;
use App\Models\User;
use App\Support\Navigation\MenuResolver;
use App\Support\Navigation\NavigationCatalog;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    app()->setLocale('en');
    $this->seed(RolePermissionSeeder::class);
    $this->seed(NavigationSeeder::class);
});

function navUser(?Role $role = null): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @return array<int, string>
 */
function menuLabels(array $groups): array
{
    return collect($groups)->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))->all();
}

it('seeds a menu for every audience', function () {
    expect(NavigationMenu::query()->pluck('audience')->all())
        ->toHaveCount(3);

    expect(NavigationMenu::query()->firstOrCreate(['audience' => NavigationAudience::User])->wasRecentlyCreated)->toBeFalse();
});

it('does not overwrite the existing main menu when seeded again', function () {
    $root = NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
    $root->groups()->where('region', NavigationRegion::Main)->delete();

    $this->seed(NavigationSeeder::class);

    $autopublishedRoutes = collect(app(NavigationCatalog::class)->autopublishableFor(NavigationAudience::Root))
        ->pluck('route_name')
        ->all();

    expect(
        NavigationItem::query()
            ->whereHas('group', fn ($query) => $query
                ->where('navigation_menu_id', $root->id)
                ->where('region', NavigationRegion::Main))
            ->whereNotIn('route_name', $autopublishedRoutes)
            ->count()
    )->toBe(0);
});

it('resolves the curated root menu', function () {
    $groups = app(MenuResolver::class)->resolve(navUser(Role::Root));
    $labels = menuLabels(array_values(array_filter($groups, fn (array $group): bool => $group['region'] !== NavigationRegion::Modules->value)));

    expect($labels)->toBe([
        'Operations center',
        'People and access',
        'Configuration', 'Assistants and limits', 'Logs',
        'Knowledge', 'Documents',
        'Packages',
        'Help center',
    ]);
    expect(collect($groups)->pluck('label')->all())->not->toContain('Developer Mode');
});

it('hides root-only tools from admin and standard users', function () {
    $adminLabels = menuLabels(app(MenuResolver::class)->resolve(navUser(Role::Admin)));
    expect($adminLabels)->toContain('Users');
    expect($adminLabels)->not->toContain('Support');
    expect($adminLabels)->not->toContain('Settings');
    expect($adminLabels)->not->toContain('Chat');

    $userLabels = menuLabels(app(MenuResolver::class)->resolve(navUser()));
    expect($userLabels)->toContain('Dashboard');
    expect($userLabels)->not->toContain('Chat');
    expect($userLabels)->not->toContain('Users');
    expect($userLabels)->not->toContain('Administration');
});

it('lets the highest role win for multi-role users', function () {
    $user = navUser(Role::Admin);
    $user->assignRole(Role::Root->value);

    expect(NavigationAudience::forUser($user))->toBe(NavigationAudience::Root);
});

it('hides an orphaned support.index menu item without breaking navigation:sync or the menu', function () {
    $root = navUser(Role::Root);
    $menu = NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
    $group = $menu->groups()->where('region', NavigationRegion::Main)->firstOrFail();

    $group->items()->create([
        'type' => NavigationItemType::Route,
        'route_name' => 'support.index',
        'label_key' => 'Support',
        'position' => 99,
        'enabled' => true,
        'source' => NavigationSource::Root,
        'overridden' => false,
    ]);

    $this->artisan('navigation:sync')->assertSuccessful();

    $routes = collect(app(MenuResolver::class)->resolve($root))
        ->flatMap(fn (array $resolvedGroup): array => $resolvedGroup['items'])
        ->pluck('route_name')
        ->all();

    expect($routes)->not->toContain('support.index');

    $this->actingAs($root)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('/support');
});

it('skips disabled groups and items', function () {
    $root = NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
    $group = $root->groups()->firstOrFail();

    $group->update(['enabled' => false]);

    $labels = menuLabels(app(MenuResolver::class)->resolve(navUser(Role::Root)));

    expect($labels)->not->toContain('Operations center');
});

it('skips items whose route no longer exists', function () {
    $root = NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
    $group = $root->groups()->where('region', NavigationRegion::Main)->skip(1)->firstOrFail();

    NavigationItem::query()->where('navigation_group_id', $group->id)->update(['route_name' => 'does.not.exist']);

    $labels = menuLabels(app(MenuResolver::class)->resolve(navUser(Role::Root)));

    expect($labels)->not->toContain('Support');
});

it('falls back to route tags when no menu row exists', function () {
    NavigationMenu::query()->delete();

    $labels = menuLabels(app(MenuResolver::class)->resolve(navUser(Role::Root)));

    expect($labels)->toContain('Dashboard');
    expect($labels)->toContain('Users');
    expect($labels)->not->toContain('Chat');
});

it('invalidates the cached menu after a change', function () {
    $resolver = app(MenuResolver::class);
    $before = menuLabels($resolver->resolve(navUser(Role::Root)));

    expect($before)->toContain('Operations center');

    $root = NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
    $root->groups()->firstOrFail()->update(['enabled' => false]);

    $after = menuLabels($resolver->resolve(navUser(Role::Root)));

    expect($after)->not->toContain('Operations center');
});
