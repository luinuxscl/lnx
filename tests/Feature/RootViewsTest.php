<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Navigation\Breadcrumbs;
use App\Support\Navigation\MenuResolver;
use App\Support\Navigation\RootViews;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(NavigationSeeder::class);
});

function rootViewsUser(?Role $role = Role::Root): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * The tabs a page draws: label => [href, current], read from its tab <nav>.
 *
 * @return array<string, array{href: string, current: bool}>
 */
function renderedTabs(string $html, string $navLabel): array
{
    preg_match('#<nav\s+aria-label="'.preg_quote($navLabel, '#').'".*?</nav>#s', $html, $nav);

    if ($nav === []) {
        return [];
    }

    preg_match_all('#<a\s+href="([^"]*)"([^>]*)>.*?<span>([^<]*)</span>#s', $nav[0], $matches, PREG_SET_ORDER);

    $tabs = [];

    foreach ($matches as $match) {
        $tabs[$match[3]] = ['href' => $match[1], 'current' => str_contains($match[2], 'aria-current="page"')];
    }

    return $tabs;
}

dataset('root views', [
    'people' => ['People and access', 'Users', [
        'Users' => 'admin.users.index',
        'Invitations' => 'admin.users.invitations',
        'Roles' => 'admin.roles.index',
    ]],
    'logs' => ['Logs', 'Activity', [
        'Activity' => 'admin.activity.index',
        'Sent emails' => 'admin.emails.index',
    ]],
    'assistants' => ['Assistants and limits', 'Usage', [
        'Provider and models' => 'admin.ai.index',
        'Usage' => 'admin.ai.usage',
        'Sam' => 'admin.sam.index',
    ]],
    'configuration' => ['Configuration', 'Setup', [
        'General' => 'admin.settings.edit',
        'Setup' => 'admin.setup.index',
        'Navigation' => 'admin.navigation.index',
        'Help center' => 'admin.help.index',
    ]],
    'packages' => ['Packages', 'Installed', [
        'Installed' => 'admin.packages.index',
        'UI components' => 'admin.packages.lnx-ui',
    ]],
]);

it('draws the tabs of each merged view on every route, marking the active one', function (string $title, string $unused, array $tabs) {
    $root = rootViewsUser();

    foreach ($tabs as $activeLabel => $activeRoute) {
        $html = $this->withSession(['locale' => 'en'])->actingAs($root)->get(route($activeRoute))->assertOk()->getContent();

        $rendered = renderedTabs($html, $title);

        expect(array_keys($rendered))->toBe(array_keys($tabs));

        foreach ($tabs as $label => $routeName) {
            expect($rendered[$label]['href'])->toBe(route($routeName))
                ->and($rendered[$label]['current'])->toBe($label === $activeLabel);
        }
    }
})->with('root views');

it('uses the vertical variant for configuration only', function () {
    $html = $this->withSession(['locale' => 'en'])->actingAs(rootViewsUser())->get(route('admin.settings.edit'))->getContent();
    expect($html)->toContain('lg:grid-cols-[14rem_minmax(0,1fr)]')
        ->and($html)->toContain('lg:flex-col');

    $html = $this->withSession(['locale' => 'en'])->actingAs(rootViewsUser())->get(route('admin.packages.index'))->getContent();
    expect($html)->not->toContain('lg:grid-cols-[14rem_minmax(0,1fr)]');
});

it('shows only the tabs the actor can open and none when a single one remains', function () {
    $admin = rootViewsUser(null);
    $admin->givePermissionTo('lnx.view_users');

    app()->setLocale('en');
    $resolved = app(RootViews::class)->resolve($admin, 'admin.users.index');

    expect(collect($resolved['items'])->pluck('label')->all())->toBe(['Users', 'Invitations']);

    $html = $this->withSession(['locale' => 'en'])->actingAs($admin)->get(route('admin.users.index'))->assertOk()->getContent();

    expect(array_keys(renderedTabs($html, 'People and access')))->toBe(['Users', 'Invitations'])
        ->and($html)->not->toContain('admin/roles');

    // A root-only view has a single openable tab for admin, so it has no tabs.
    expect(app(RootViews::class)->resolve($admin, 'admin.activity.index'))->toBeNull();
});

it('keeps the page own title when the view draws no tabs', function () {
    $user = rootViewsUser(null);
    $user->givePermissionTo('lnx.manage_roles');

    $html = $this->withSession(['locale' => 'en'])->actingAs($user)->get(route('admin.roles.index'))->assertOk()->getContent();

    expect(renderedTabs($html, 'People and access'))->toBe([])
        ->and(app(RootViews::class)->resolve($user, 'admin.roles.index'))->toBeNull();
});

it('keeps the view menu item active on every sibling tab for root only', function () {
    $root = rootViewsUser();

    foreach (['admin.roles.index', 'admin.users.invitations', 'admin.users.index'] as $routeName) {
        $this->actingAs($root)->get(route($routeName));

        $current = collect(app(MenuResolver::class)->resolve($root))
            ->flatMap(fn (array $group): array => $group['items'])
            ->where('current', true)
            ->pluck('label')
            ->all();

        expect($current)->toBe(['Personas y acceso']);
    }

    $this->actingAs($root)->get(route('admin.ai.usage'));

    $current = collect(app(MenuResolver::class)->resolve($root))
        ->flatMap(fn (array $group): array => $group['items'])
        ->where('current', true)
        ->pluck('label')
        ->all();

    expect($current)->toBe(['Asistentes y límites']);
});

it('does not merge the sidebar items of admin', function () {
    $admin = rootViewsUser(Role::Admin);
    $admin->givePermissionTo(['lnx.view_users', 'lnx.manage_roles']);

    $this->actingAs($admin)->get(route('admin.roles.index'));

    $current = collect(app(MenuResolver::class)->resolve($admin))
        ->flatMap(fn (array $group): array => $group['items'])
        ->where('current', true)
        ->pluck('label')
        ->all();

    expect($current)->toHaveCount(1)->and($current)->not->toContain('Personas y acceso');
});

it('builds a View > Tab breadcrumb and calls the root dashboard the operations center', function () {
    $root = rootViewsUser();

    $this->withSession(['locale' => 'en'])->actingAs($root)->get(route('admin.users.invitations'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="page-breadcrumbs"', 'People and access', 'Invitations']);

    $this->withSession(['locale' => 'en'])->actingAs($root)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="page-breadcrumbs"', 'Operations center']);

    $this->withSession(['locale' => 'en'])->actingAs($root)->get(route('admin.ai.usage'));

    expect(app(Breadcrumbs::class)->resolve())->toBe([
        ['label' => 'Assistants and limits', 'href' => route('admin.ai.index')],
        ['label' => 'Usage', 'href' => null],
    ]);
});

it('shows the page-tabs examples in the lnx-ui gallery', function () {
    $this->withSession(['locale' => 'en'])->actingAs(rootViewsUser())->get(route('admin.packages.lnx-ui'))
        ->assertOk()
        ->assertSee('id="page-tabs"', false)
        ->assertSee('x-lnx-ui::page-tabs');
});
