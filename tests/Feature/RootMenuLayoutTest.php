<?php

use App\Actions\NavigationSync;
use App\Enums\AdministrativeAction;
use App\Enums\NavigationAudience;
use App\Enums\NavigationItemType;
use App\Enums\NavigationRegion;
use App\Enums\NavigationSource;
use App\Enums\Role;
use App\Livewire\Navigation\Index;
use App\Models\AdministrativeActivity;
use App\Models\NavigationGroup;
use App\Models\NavigationItem;
use App\Models\NavigationMenu;
use App\Models\User;
use App\Support\Navigation\RootMenuLayout;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('en');
    $this->seed(RolePermissionSeeder::class);
});

/**
 * @param  array<string, mixed>  $tag
 */
function layoutTagRoute(string $name, array $tag): void
{
    Route::get('/testing/'.$name, fn (): string => 'ok')->name($name)->menu($tag);
    Route::getRoutes()->refreshNameLookups();
}

/**
 * @return array<string, mixed>
 */
function packageTag(string $group = 'Billing', array $audiences = ['root']): array
{
    return [
        'label' => 'Invoices',
        'icon' => 'banknotes',
        'group' => $group,
        'group_icon' => 'banknotes',
        'audiences' => $audiences,
        'auto' => true,
    ];
}

function layoutRootMenu(): NavigationMenu
{
    return NavigationMenu::query()->where('audience', NavigationAudience::Root)->firstOrFail();
}

/**
 * Rebuild the root menu as releases before ADR 0005 left it: a «Developer Mode»
 * group in `bottom` and the catalog groups in `main`.
 */
function legacyRootMenu(bool $withRoles = true): NavigationMenu
{
    $menu = NavigationMenu::query()->firstOrCreate(['audience' => NavigationAudience::Root]);
    $menu->groups()->delete();

    $menu->groups()->create(['region' => NavigationRegion::Main, 'position' => 0, 'source' => NavigationSource::Catalog])
        ->items()->create(['type' => NavigationItemType::Route, 'route_name' => 'dashboard', 'position' => 0, 'source' => NavigationSource::Catalog]);

    $menu->groups()->create(['region' => NavigationRegion::Main, 'label_key' => 'Administration', 'position' => 1, 'enabled' => false, 'overridden' => true, 'source' => NavigationSource::Catalog])
        ->items()->create(['type' => NavigationItemType::Route, 'route_name' => 'admin.users.index', 'position' => 0, 'source' => NavigationSource::Catalog]);

    $developer = $menu->groups()->create(['region' => NavigationRegion::Bottom, 'label_key' => 'Developer Mode', 'icon' => 'code-bracket', 'position' => 0, 'source' => NavigationSource::Root]);

    $routes = RootMenuLayout::legacyRouteLists()[$withRoles ? 0 : 1];

    foreach ($routes as $position => $route) {
        $developer->items()->create([
            'type' => NavigationItemType::Route,
            'route_name' => $route,
            'label_key' => $route === 'admin.ai.usage' ? 'AI usage' : null,
            'position' => $position,
            'source' => NavigationSource::Root,
        ]);
    }

    return $menu;
}

/**
 * @return array<int, array{string|null, array<int, string>}>
 */
function regionStructure(NavigationMenu $menu, NavigationRegion $region): array
{
    return $menu->groups()->where('region', $region)->with('items')->get()
        ->map(fn (NavigationGroup $group): array => [$group->label_key, $group->items->pluck('route_name')->all()])
        // Installed packages (oauth, webhooks…) publish their own groups into modules.
        ->reject(fn (array $group): bool => $region === NavigationRegion::Modules && ! str_starts_with((string) ($group[1][0] ?? ''), 'test.'))
        ->values()
        ->all();
}

function expectedMain(): array
{
    return [
        [null, ['dashboard']],
        ['Access control', ['admin.users.index', 'support.index']],
        ['Platform', ['admin.settings.edit', 'admin.ai.index', 'admin.activity.index']],
        ['AI tools', ['knowledge.index', 'documents.index']],
        ['Development', ['admin.packages.index']],
    ];
}

it('gives a new install the curated root menu', function () {
    $this->seed(NavigationSeeder::class);

    $menu = layoutRootMenu();

    expect(regionStructure($menu, NavigationRegion::Main))->toBe(expectedMain())
        ->and(regionStructure($menu, NavigationRegion::Bottom))->toBe([[null, ['help.index']]])
        ->and($menu->groups()->where('region', NavigationRegion::Main)->get()->every(fn ($group): bool => $group->source === NavigationSource::Root))->toBeTrue()
        ->and(NavigationItem::query()->where('route_name', 'dashboard')->whereHas('group', fn ($query) => $query->where('navigation_menu_id', $menu->id))->first()->label_key)->toBe('Operations center');
});

it('does not duplicate kit routes with auto tags nor create the roles route', function () {
    $this->seed(NavigationSeeder::class);

    $menuId = layoutRootMenu()->id;
    $count = fn (string $route): int => NavigationItem::query()
        ->where('route_name', $route)
        ->whereHas('group', fn ($query) => $query->where('navigation_menu_id', $menuId))
        ->count();

    expect($count('admin.users.index'))->toBe(1)
        ->and($count('admin.roles.index'))->toBe(0);
});

it('upgrades an intact legacy layout in both variants', function (bool $withRoles) {
    layoutTagRoute('test.invoices', packageTag());
    $menu = legacyRootMenu($withRoles);

    $billing = $menu->groups()->create(['region' => NavigationRegion::Main, 'label_key' => 'Billing', 'position' => 2, 'source' => NavigationSource::Catalog]);
    $billing->items()->create(['type' => NavigationItemType::Route, 'route_name' => 'test.invoices', 'position' => 0, 'source' => NavigationSource::Catalog]);

    $this->seed(NavigationSeeder::class);

    expect(regionStructure($menu, NavigationRegion::Main))->toBe(expectedMain())
        ->and(regionStructure($menu, NavigationRegion::Bottom))->toBe([[null, ['help.index']]])
        ->and(regionStructure($menu, NavigationRegion::Modules))->toBe([['Billing', ['test.invoices']]])
        ->and($menu->groups()->where('label_key', 'Developer Mode')->exists())->toBeFalse()
        ->and($menu->groups()->where('label_key', 'Administration')->exists())->toBeFalse()
        ->and($billing->fresh()->region)->toBe(NavigationRegion::Modules);

    // Re-running changes nothing.
    $this->seed(NavigationSeeder::class);

    expect(regionStructure($menu, NavigationRegion::Main))->toBe(expectedMain())
        ->and(regionStructure($menu, NavigationRegion::Modules))->toBe([['Billing', ['test.invoices']]]);
})->with([true, false]);

it('leaves a customized legacy layout alone and warns from navigation:sync', function () {
    $menu = legacyRootMenu();
    NavigationItem::query()->where('route_name', 'support.index')->update(['enabled' => false]);

    $before = regionStructure($menu, NavigationRegion::Bottom);
    $ids = $menu->groups()->where('region', '!=', NavigationRegion::Modules)->pluck('id')->all();

    $this->seed(NavigationSeeder::class);

    expect($menu->groups()->where('region', '!=', NavigationRegion::Modules)->pluck('id')->all())->toBe($ids)
        ->and(regionStructure($menu, NavigationRegion::Bottom))->toBe($before);

    $this->artisan('navigation:sync')
        ->expectsOutputToContain('The root menu is customized; use Restore recommended menu in Navigation.')
        ->assertSuccessful();
});

it('does not warn when the menu is already the recommended one', function () {
    $this->seed(NavigationSeeder::class);

    $this->artisan('navigation:sync')
        ->doesntExpectOutputToContain('customized')
        ->assertSuccessful();
});

it('places package routes of root in modules and those of admin in main', function () {
    $this->seed(NavigationSeeder::class);

    layoutTagRoute('test.invoices', packageTag('Billing', ['root', 'admin']));

    app(NavigationSync::class)->handle();

    $root = NavigationItem::query()->where('route_name', 'test.invoices')
        ->whereHas('group', fn ($query) => $query->where('navigation_menu_id', layoutRootMenu()->id))->firstOrFail();
    $admin = NavigationItem::query()->where('route_name', 'test.invoices')
        ->whereHas('group', fn ($query) => $query->where('navigation_menu_id', NavigationMenu::query()->where('audience', NavigationAudience::Admin)->value('id')))->firstOrFail();

    expect($root->group->region)->toBe(NavigationRegion::Modules)
        ->and($root->group->label_key)->toBe('Billing')
        ->and($admin->group->region)->toBe(NavigationRegion::Main);

    app(NavigationSync::class)->handle();

    expect(NavigationItem::query()->where('route_name', 'test.invoices')->count())->toBe(2);
});

it('does not recreate a package route root moved to main', function () {
    $this->seed(NavigationSeeder::class);
    layoutTagRoute('test.invoices', packageTag());

    $platform = layoutRootMenu()->groups()->where('label_key', 'Platform')->firstOrFail();
    $platform->items()->create(['type' => NavigationItemType::Route, 'route_name' => 'test.invoices', 'position' => 9, 'source' => NavigationSource::Root]);

    app(NavigationSync::class)->handle(NavigationAudience::Root);

    expect(NavigationItem::query()->where('route_name', 'test.invoices')->count())->toBe(1);
});

it('paints fixed headings for the root menu and a collapsed modules block', function () {
    app()->setLocale('es');
    layoutTagRoute('test.invoices', packageTag());
    $this->seed(NavigationSeeder::class);

    $root = User::factory()->create();
    $root->assignRole(Role::Root->value);

    $html = $this->actingAs($root)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Módulos')
        ->and($html)->toContain('Billing')
        ->and(preg_match_all('/open\s+data-flux-sidebar-group/', $html))->toBe(0);

    $this->actingAs($root)->get(route('dashboard'))
        ->assertSeeInOrder(['Centro de operación', 'Personas y acceso', 'Registros', 'Paquetes', 'Módulos', 'Billing', 'Centro de ayuda']);

    // Fixed headings are not disclosures: only the modules group is expandable.
    expect(substr_count($html, '<ui-disclosure'))->toBeGreaterThanOrEqual(1);
    expect($html)->not->toContain('Developer Mode');
});

it('keeps the admin and user menus as they were', function () {
    $this->seed(NavigationSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertDontSee('Módulos')
        ->assertDontSee('Centro de operación');

    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertDontSee('Módulos');
});

it('restores the recommended menu from the navigation manager', function () {
    layoutTagRoute('test.invoices', packageTag());
    $menu = legacyRootMenu();
    $menu->groups()->create(['region' => NavigationRegion::Main, 'label_key' => 'Billing', 'position' => 5, 'source' => NavigationSource::Catalog])
        ->items()->create(['type' => NavigationItemType::Route, 'route_name' => 'test.invoices', 'position' => 0, 'source' => NavigationSource::Catalog]);
    NavigationItem::query()->where('route_name', 'support.index')->update(['enabled' => false]);

    $this->seed(NavigationSeeder::class);

    expect(RootMenuLayout::isLegacyCustomized($menu))->toBeTrue();

    $root = User::factory()->create();
    $root->assignRole(Role::Root->value);

    Livewire::actingAs($root)->test(Index::class)
        ->assertSee('Restore recommended menu')
        ->call('restoreRecommendedMenu')
        ->assertHasNoErrors();

    expect(regionStructure($menu, NavigationRegion::Main))->toBe(expectedMain())
        ->and(regionStructure($menu, NavigationRegion::Bottom))->toBe([[null, ['help.index']]])
        ->and(regionStructure($menu, NavigationRegion::Modules))->toBe([['Billing', ['test.invoices']]])
        ->and(RootMenuLayout::isLegacyCustomized($menu))->toBeFalse()
        ->and(AdministrativeActivity::query()->where('action', AdministrativeAction::NavigationMenuRestored)->count())->toBe(1);
});

it('offers the modules region and the restore button only for root', function () {
    $this->seed(NavigationSeeder::class);

    $root = User::factory()->create();
    $root->assignRole(Role::Root->value);

    Livewire::actingAs($root)->test(Index::class)
        ->assertSee('Restore recommended menu')
        ->set('region', 'modules')
        ->assertSet('region', 'modules')
        ->set('audience', 'admin')
        ->assertSet('region', 'main')
        ->assertDontSee('Restore recommended menu')
        ->call('restoreRecommendedMenu');

    expect(regionStructure(layoutRootMenu(), NavigationRegion::Main))->toBe(expectedMain());
});
