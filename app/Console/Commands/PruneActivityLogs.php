<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\SettingService;
use Illuminate\Console\Command;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity-log:prune';

    protected $description = 'Delete old non-financial activity log rows when retention is configured';

    /**
     * Financial / audit modules are never pruned by this command.
     *
     * @var array<int,string>
     */
    public const FINANCE_MODULES = [
        'Accounting',
        'Income',
        'Expense',
        'Backup',
        'Loan',
        'Subscription',
        'MemberShare',
        'Welfare',
        'MemberExit',
        'Charge',
        'Teller',
        'Investment',
        'Land',
        'Asset',
        'Finance',
    ];

    public function handle(SettingService $settings): int
    {
        $months = (int) $settings->get('activity_log_retention_months', 0);

        if ($months < 1) {
            $this->info('Activity log retention is disabled (activity_log_retention_months).');

            return self::SUCCESS;
        }

        $cutoff = now()->subMonths($months);

        $deleted = ActivityLog::query()
            ->where('created_at', '<', $cutoff)
            ->whereNotIn('module', self::FINANCE_MODULES)
            ->delete();

        $this->info("Pruned {$deleted} activity log row(s) older than {$months} month(s).");

        return self::SUCCESS;
    }
}