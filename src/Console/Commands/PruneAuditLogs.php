<?php

namespace Williamug\Audited\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune
                            {--months= : Number of months to retain (overrides config)}
                            {--ignore-scopes : Also prune entries hidden by global scopes, such as a tenant scope}
                            {--dry-run : Preview how many logs would be deleted without deleting}';

    protected $description = 'Delete audit logs older than the configured retention period';

    public function handle(): int
    {
        $value = $this->option('months') ?? config('audit.prune_after_months');

        if ($value === null) {
            $this->warn('Pruning is disabled (prune_after_months is null). Pass --months=N to override.');
            return self::SUCCESS;
        }

        // A plain (int) cast would turn 'abc' into 0 and delete every entry.
        $months = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($months === false) {
            $this->error('The number of months must be a whole number of 1 or more. Nothing was deleted.');
            return self::FAILURE;
        }

        $cutoff = now()->subMonths($months);
        $modelClass = config('audit.model');
        $query = $modelClass::query()->where('created_at', '<', $cutoff);

        // Scopes on a custom model usually read auth()->user(), which is null
        // here, so they can hide most of the table from this command.
        $scopes = array_diff(array_keys((new $modelClass)->getGlobalScopes()), [SoftDeletingScope::class]);

        if ($scopes !== []) {
            $unscoped = $modelClass::query()->withoutGlobalScopes($scopes)->where('created_at', '<', $cutoff);

            if ($this->option('ignore-scopes')) {
                $query = $unscoped;
            } else {
                $this->warnAboutHiddenEntries($unscoped->count() - $query->count());
            }
        }

        if ($this->option('dry-run')) {
            $count = $query->count();
            $this->info("[dry-run] Would prune {$count} audit log(s) older than {$months} month(s) (before {$cutoff->toDateString()}).");
            return self::SUCCESS;
        }

        $deleted = $query->delete();

        $this->info("Pruned {$deleted} audit log(s) older than {$months} month(s) (before {$cutoff->toDateString()}).");

        return self::SUCCESS;
    }

    private function warnAboutHiddenEntries(int $hidden): void
    {
        if ($hidden < 1) {
            return;
        }

        $message = "{$hidden} expired audit log(s) are hidden by a global scope and were not pruned. "
            . 'Run audit:prune --ignore-scopes to include them.';

        $this->warn($message);

        // Scheduled runs have no visible output, so leave a trace in the log.
        logger()->warning($message);
    }
}
