<?php

namespace App\Console\Commands;

use App\Actions\NavigationSync;
use App\Enums\NavigationAudience;
use App\Models\NavigationMenu;
use App\Support\Navigation\RootMenuLayout;
use Illuminate\Console\Command;

class NavigationSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'navigation:sync {--audience= : Reconcile only one audience (root, admin or user)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reconcile the managed navigation with the routes tagged by packages';

    /**
     * Execute the console command.
     */
    public function handle(NavigationSync $sync): int
    {
        $audience = null;
        $option = $this->option('audience');

        if ($option !== null) {
            $audience = is_string($option) ? NavigationAudience::tryFrom($option) : null;

            if ($audience === null) {
                $this->error('Unknown audience. Use root, admin or user.');

                return self::FAILURE;
            }
        }

        $summary = $sync->handle($audience);

        foreach ($summary as $name => $counts) {
            $this->info(sprintf(
                '%s: %d created, %d updated, %d hidden.',
                ucfirst($name),
                $counts['created'],
                $counts['updated'],
                $counts['hidden'],
            ));
        }

        if (($audience === null || $audience === NavigationAudience::Root) && $this->rootMenuIsCustomized()) {
            $this->warn(__('The root menu is customized; use Restore recommended menu in Navigation.'));
        }

        return self::SUCCESS;
    }

    /**
     * Root still has the previous layout, changed by hand, so the upgrade did
     * not replace it with the recommended one.
     */
    private function rootMenuIsCustomized(): bool
    {
        $menu = NavigationMenu::query()->where('audience', NavigationAudience::Root)->first();

        return $menu !== null && RootMenuLayout::isLegacyCustomized($menu);
    }
}
