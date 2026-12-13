<?php

namespace App\Actions;

use App\Enums\NavigationItemType;
use App\Enums\NavigationRegion;
use App\Models\NavigationGroup;
use App\Models\NavigationMenu;
use App\Support\Navigation\NavigationCache;
use App\Support\Navigation\RootMenuLayout;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the root menu with the layout the kit recommends (ADR 0005).
 *
 * `main` and `bottom` are replaced by the curated groups. Groups that hold
 * anything that is not a kit route (package routes, root-authored links) are
 * not lost: they move to `modules`, the kit's own routes inside them are
 * dropped because the curated layout already places them. Groups that hold only
 * kit routes (the previous «Developer Mode», retired legacy groups, the previous
 * curated groups) are deleted. Existing `modules` groups are kept.
 */
class ApplyRootMenuLayout
{
    public function handle(NavigationMenu $menu): void
    {
        DB::transaction(function () use ($menu): void {
            $position = (int) $menu->groups()->where('region', NavigationRegion::Modules)->max('position');
            $hasModules = $menu->groups()->where('region', NavigationRegion::Modules)->exists();
            $next = $hasModules ? $position + 1 : 0;

            $groups = $menu->groups()
                ->whereIn('region', [NavigationRegion::Main, NavigationRegion::Bottom])
                ->with('items')
                ->get()
                ->sortBy(fn (NavigationGroup $group): array => [$group->region === NavigationRegion::Main ? 0 : 1, $group->position, $group->id])
                ->values();

            foreach ($groups as $group) {
                $legacyKitRoutes = $group->label_key === RootMenuLayout::LEGACY_GROUP
                    ? RootMenuLayout::legacyRouteLists()[0]
                    : [];

                $foreign = $group->items->filter(fn ($item): bool => $item->type === NavigationItemType::Link
                    || (! in_array($item->route_name, RootMenuLayout::KIT_ROUTES, true)
                        && ! in_array($item->route_name, $legacyKitRoutes, true)));

                if ($foreign->isEmpty()) {
                    $group->delete();

                    continue;
                }

                $group->items->diff($foreign)->each->delete();
                $group->update(['region' => NavigationRegion::Modules, 'position' => $next++]);
            }

            RootMenuLayout::build($menu, NavigationRegion::Main, RootMenuLayout::mainGroups());
            RootMenuLayout::build($menu, NavigationRegion::Bottom, RootMenuLayout::bottomGroups());
        });

        NavigationCache::flush();
    }
}
