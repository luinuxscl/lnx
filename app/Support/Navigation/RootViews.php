<?php

namespace App\Support\Navigation;

use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * The merged views of the root menu (ADR 0005, section 4).
 *
 * Each view is one sidebar entry whose existing routes are its tabs. This is
 * the single definition: the tab bar, the sidebar's active item and the
 * breadcrumb all read it. A tab is shown only when the actor can open its
 * route, using the same `can:`, `role:` and `permission:` rules the route
 * middleware enforces, so no permission is duplicated here.
 */
class RootViews
{
    /**
     * @return array<string, array{title: string, variant: string, tabs: array<int, array{label: string, route: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'people' => [
                'title' => 'People and access',
                'variant' => 'horizontal',
                'tabs' => [
                    ['label' => 'Users', 'route' => 'admin.users.index'],
                    ['label' => 'Invitations', 'route' => 'admin.users.invitations'],
                    ['label' => 'Roles', 'route' => 'admin.roles.index'],
                ],
            ],
            'logs' => [
                'title' => 'Logs',
                'variant' => 'horizontal',
                'tabs' => [
                    ['label' => 'Activity', 'route' => 'admin.activity.index'],
                    ['label' => 'Sent emails', 'route' => 'admin.emails.index'],
                ],
            ],
            'assistants' => [
                'title' => 'Assistants and limits',
                'variant' => 'horizontal',
                'tabs' => [
                    ['label' => 'Provider and models', 'route' => 'admin.ai.index'],
                    ['label' => 'Usage', 'route' => 'admin.ai.usage'],
                    ['label' => 'Sam', 'route' => 'admin.sam.index'],
                ],
            ],
            'configuration' => [
                'title' => 'Configuration',
                'variant' => 'vertical',
                'tabs' => [
                    ['label' => 'General', 'route' => 'admin.settings.edit'],
                    ['label' => 'Setup', 'route' => 'admin.setup.index'],
                    ['label' => 'Navigation', 'route' => 'admin.navigation.index'],
                    ['label' => 'Help center', 'route' => 'admin.help.index'],
                ],
            ],
            'packages' => [
                'title' => 'Packages',
                'variant' => 'horizontal',
                'tabs' => [
                    ['label' => 'Installed', 'route' => 'admin.packages.index'],
                    ['label' => 'UI components', 'route' => 'admin.packages.lnx-ui'],
                ],
            ],
        ];
    }

    /**
     * The view a route belongs to.
     *
     * @return array{title: string, variant: string, tabs: array<int, array{label: string, route: string}>}|null
     */
    public static function forRoute(?string $routeName): ?array
    {
        if ($routeName === null) {
            return null;
        }

        foreach (self::definitions() as $view) {
            foreach ($view['tabs'] as $tab) {
                if ($tab['route'] === $routeName) {
                    return $view;
                }
            }
        }

        return null;
    }

    /**
     * Every route of the view the given route belongs to (itself included).
     *
     * @return array<int, string>
     */
    public static function siblings(?string $routeName): array
    {
        $view = self::forRoute($routeName);

        return $view === null ? [] : array_column($view['tabs'], 'route');
    }

    /**
     * The view of a route with its tabs filtered to what the actor can open,
     * or null when the route is in no view or fewer than two tabs remain (a
     * lone tab is just the page).
     *
     * @return array{title: string, variant: string, items: array<int, array{label: string, href: string, current: bool, route: string}>}|null
     */
    public function resolve(?User $user, ?string $routeName): ?array
    {
        $view = self::forRoute($routeName);

        if ($user === null || $view === null) {
            return null;
        }

        $items = [];

        foreach ($view['tabs'] as $tab) {
            if (! $this->canOpen($user, $tab['route'])) {
                continue;
            }

            $items[] = [
                'label' => (string) __($tab['label']),
                'href' => route($tab['route']),
                'current' => $tab['route'] === $routeName,
                'route' => $tab['route'],
            ];
        }

        if (count($items) < 2) {
            return null;
        }

        return [
            'title' => (string) __($view['title']),
            'variant' => $view['variant'],
            'items' => $items,
        ];
    }

    /**
     * Whether the actor passes the access rules declared on the route.
     */
    public function canOpen(User $user, string $routeName): bool
    {
        $route = Route::getRoutes()->getByName($routeName);

        if (! $route instanceof RoutingRoute) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_contains($middleware, ':')) {
                continue;
            }

            [$name, $arguments] = explode(':', $middleware, 2);
            $values = array_filter(preg_split('/[|,]/', $arguments) ?: []);

            $allowed = match ($name) {
                'can' => $values === [] || $user->can((string) reset($values)),
                'role' => $user->hasAnyRole($values),
                'permission' => $user->hasAnyPermission($values),
                'role_or_permission' => $user->hasAnyRole($values) || $user->hasAnyPermission($values),
                default => true,
            };

            if (! $allowed) {
                return false;
            }
        }

        return true;
    }
}
