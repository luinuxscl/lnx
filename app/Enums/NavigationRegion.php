<?php

namespace App\Enums;

enum NavigationRegion: string
{
    case Main = 'main';

    case Modules = 'modules';

    case Bottom = 'bottom';

    /**
     * The region where the reconciler places autopublished routes for the
     * audience: `modules` for root (whose `main` is curated by the kit) and
     * `main` for everyone else.
     */
    public static function autopublishFor(NavigationAudience $audience): self
    {
        return $audience === NavigationAudience::Root ? self::Modules : self::Main;
    }

    /**
     * Regions in the order the sidebar paints them.
     *
     * @return array<int, self>
     */
    public static function sidebarOrder(): array
    {
        return [self::Main, self::Modules, self::Bottom];
    }

    public function label(): string
    {
        return match ($this) {
            self::Main => 'Main',
            self::Modules => 'Modules',
            self::Bottom => 'Bottom',
        };
    }
}
