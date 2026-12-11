<?php

namespace App\Console\Commands;

use App\Actions\SyncPermissions;
use Illuminate\Console\Command;

class PermissionsSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'permissions:sync {--prune : Remove permissions in the database that are no longer declared by any package}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reconcile the permissions declared by packages with the database';

    /**
     * Execute the console command.
     */
    public function handle(SyncPermissions $sync): int
    {
        $prune = (bool) $this->option('prune');
        $summary = $sync->handle(prune: $prune);

        $this->info(sprintf(
            'Permissions: %d created, %d granted to admin.',
            $summary['created'],
            $summary['granted'],
        ));

        $this->info(sprintf(
            'Role templates: %d created, %d updated.',
            $summary['templates_created'],
            $summary['templates_updated'],
        ));

        foreach ($summary['templates_edited'] as $template => $diff) {
            $this->warn(sprintf(
                'Edited role template [%s] skipped (missing: %s; extra: %s).',
                $template,
                $diff['missing'] !== [] ? implode(', ', $diff['missing']) : 'none',
                $diff['extra'] !== [] ? implode(', ', $diff['extra']) : 'none',
            ));
        }

        foreach ($summary['templates_conflicts'] as $template) {
            $this->warn(sprintf(
                'Role template [%s] conflicts with an existing non-template role and was skipped.',
                $template,
            ));
        }

        foreach ($summary['templates_unknown_permissions'] as $template => $unknown) {
            $this->warn(sprintf(
                'Role template [%s] references unknown permissions (skipped): %s',
                $template,
                implode(', ', $unknown),
            ));
        }

        foreach ($summary['templates_detached'] as $roleName) {
            $this->warn(sprintf(
                'Detached missing role template from role [%s].',
                $roleName,
            ));
        }

        if ($summary['orphaned'] !== []) {
            if ($prune) {
                $this->info(sprintf(
                    'Pruned %d orphaned permission(s): %s',
                    $summary['pruned'],
                    implode(', ', $summary['orphaned']),
                ));
            } else {
                $this->warn(sprintf(
                    'Orphaned permissions (run with --prune to remove): %s',
                    implode(', ', $summary['orphaned']),
                ));
            }
        }

        return self::SUCCESS;
    }
}
