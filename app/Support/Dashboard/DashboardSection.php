<?php

namespace App\Support\Dashboard;

/**
 * Fixed sections the dashboard host renders, in this order.
 *
 * A package never creates a section: it declares which one its widget belongs
 * to, so the page keeps a predictable structure across products. `Operations`
 * belongs to root's operations center and is not part of the regular host.
 */
enum DashboardSection: string
{
    case Sam = 'sam';
    case Stats = 'stats';
    case Access = 'access';
    case Operations = 'operations';

    public function label(): string
    {
        return match ($this) {
            self::Sam => __('Sam'),
            self::Stats => __('Stats'),
            self::Access => __('Access'),
            self::Operations => __('Operations'),
        };
    }

    public function order(): int
    {
        return match ($this) {
            self::Sam => 10,
            self::Stats => 20,
            self::Access => 30,
            self::Operations => 40,
        };
    }
}
