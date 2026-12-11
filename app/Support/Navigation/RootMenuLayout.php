<?php

namespace App\Support\Navigation;

use App\Enums\NavigationItemType;
use App\Enums\NavigationRegion;
use App\Enums\NavigationSource;
use App\Models\NavigationMenu;

/**
 * The curated menu the kit ships for the root audience (ADR 0005).
 *
 * This is the single definition of the recommended layout: the seeder uses it
 * for new installs and upgrades, "Restore recommended menu" uses it to rebuild
 * it and the tests assert against it. It also knows how to recognise the
 * previous layout (a lone «Developer Mode» group in `bottom`) so an upgrade can
 * replace it only when root never touched it.
 */
class RootMenuLayout
{
    public const LEGACY_GROUP = 'Developer Mode';

    /**
     * Routes that belong to the kit's own consoles. Package routes are every
     * other route: they live in `modules`.
     *
     * @var array<int, string>
     */
    public const KIT_ROUTES = [
        'dashboard',
        'support.index',
        'admin.users.index',
        'admin.roles.index',
        'admin.activity.index',
        'admin.sam.index',
        'admin.settings.edit',
        'admin.setup.index',
        'admin.ai.index',
        'admin.ai.usage',
        'admin.navigation.index',
        'admin.help.index',
        'admin.packages.index',
        'admin.packages.lnx-ui',
        'help.index',
        'knowledge.index',
        'documents.index',
    ];

    /**
     * Groups of the curated `main` region, in order.
     *
     * @return array<int, array{label_key: ?string, icon: ?string, items: array<int, array<string, mixed>>}>
     */
    public static function mainGroups(): array
    {
        return [
            ['label_key' => null, 'icon' => null, 'items' => [
                ['route_name' => 'dashboard', 'label_key' => 'Operations center'],
            ]],
            ['label_key' => 'Access control', 'icon' => 'key', 'items' => [
                ['route_name' => 'admin.users.index', 'label_key' => 'People and access'],
                ['route_name' => 'support.index'],
            ]],
            ['label_key' => 'Platform', 'icon' => 'cog-6-tooth', 'items' => [
                ['route_name' => 'admin.settings.edit', 'label_key' => 'Configuration'],
                ['route_name' => 'admin.ai.index', 'label_key' => 'Assistants and limits'],
                ['route_name' => 'admin.activity.index', 'label_key' => 'Logs'],
            ]],
            ['label_key' => 'AI tools', 'icon' => 'sparkles', 'items' => [
                ['route_name' => 'knowledge.index', 'label_key' => 'Knowledge'],
                ['route_name' => 'documents.index', 'label_key' => 'Documents'],
            ]],
            ['label_key' => 'Development', 'icon' => 'code-bracket', 'items' => [
                ['route_name' => 'admin.packages.index', 'label_key' => 'Packages'],
            ]],
        ];
    }

    /**
     * Groups of the curated `bottom` region: only the help center.
     *
     * @return array<int, array{label_key: ?string, icon: ?string, items: array<int, array<string, mixed>>}>
     */
    public static function bottomGroups(): array
    {
        return [
            ['label_key' => null, 'icon' => null, 'items' => [
                ['route_name' => 'help.index'],
            ]],
        ];
    }

    /**
     * The «Developer Mode» layout of previous releases, in its two variants
     * (with and without `admin.roles.index`).
     *
     * @return array<int, array<int, string>>
     */
    public static function legacyRouteLists(): array
    {
        $withRoles = [
            'support.index',
            'admin.users.index',
            'admin.roles.index',
            'admin.activity.index',
            'admin.sam.index',
            'admin.settings.edit',
            'admin.setup.index',
            'admin.ai.index',
            'admin.navigation.index',
            'admin.help.index',
            'admin.packages.index',
            'admin.packages.lnx-ui',
            'help.index',
            'knowledge.index',
            'documents.index',
            'admin.ai.usage',
        ];

        return [
            $withRoles,
            array_values(array_diff($withRoles, ['admin.roles.index'])),
        ];
    }

    /**
     * Create the curated groups of a region for the menu.
     *
     * @param  array<int, array{label_key: ?string, icon: ?string, items: array<int, array<string, mixed>>}>  $groups
     */
    public static function build(NavigationMenu $menu, NavigationRegion $region, array $groups): void
    {
        foreach (array_values($groups) as $groupPosition => $group) {
            $created = $menu->groups()->create([
                'region' => $region,
                'label_key' => $group['label_key'],
                'icon' => $group['icon'],
                'position' => $groupPosition,
                'enabled' => true,
                'source' => NavigationSource::Root,
                'overridden' => false,
            ]);

            foreach (array_values($group['items']) as $itemPosition => $item) {
                $created->items()->create([
                    'type' => NavigationItemType::Route,
                    'route_name' => $item['route_name'],
                    'label_key' => $item['label_key'] ?? null,
                    'icon' => $item['icon'] ?? null,
                    'position' => $itemPosition,
                    'enabled' => true,
                    'source' => NavigationSource::Root,
                    'overridden' => false,
                ]);
            }
        }
    }

    /**
     * Whether the saved root menu is the previous layout exactly as the kit
     * seeded it: `bottom` holds a single enabled «Developer Mode» group of
     * source root with one of the default lists (no edited, hidden, added or
     * reordered items) and `main` has no root-authored groups. A menu that
     * never had a curated `bottom` (pre-region installs) counts as untouched.
     */
    public static function isLegacyIntact(NavigationMenu $menu): bool
    {
        $groups = $menu->groups()->get();

        $main = $groups->where('region', NavigationRegion::Main);
        $bottom = $groups->where('region', NavigationRegion::Bottom);

        if ($main->contains(fn ($group): bool => $group->source === NavigationSource::Root)) {
            return false;
        }

        if ($bottom->isEmpty()) {
            return true;
        }

        if ($bottom->count() !== 1) {
            return false;
        }

        $group = $bottom->first();

        if ($group->label_key !== self::LEGACY_GROUP
            || $group->source !== NavigationSource::Root
            || ! $group->enabled
            || $group->overridden) {
            return false;
        }

        $items = $group->items()->get();

        foreach ($items as $item) {
            if ($item->type !== NavigationItemType::Route
                || $item->source !== NavigationSource::Root
                || ! $item->enabled
                || $item->overridden
                || ($item->label_key !== null && ! ($item->route_name === 'admin.ai.usage' && $item->label_key === 'AI usage'))) {
                return false;
            }
        }

        return in_array($items->pluck('route_name')->all(), self::legacyRouteLists(), true);
    }

    /**
     * Whether the root menu still carries the previous layout but root changed
     * it, so the upgrade left it alone and the recommended menu has to be
     * restored by hand.
     */
    public static function isLegacyCustomized(NavigationMenu $menu): bool
    {
        if (self::isLegacyIntact($menu)) {
            return false;
        }

        return $menu->groups()
            ->where('region', NavigationRegion::Bottom)
            ->where('label_key', self::LEGACY_GROUP)
            ->exists();
    }
}
