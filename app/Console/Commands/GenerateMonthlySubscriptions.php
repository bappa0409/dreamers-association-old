<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * @deprecated Use subscriptions:generate-dues (scheduled in routes/console.php).
 */
class GenerateMonthlySubscriptions extends Command
{
    protected $signature='subscriptions:generate
        {--year=}
        {--month=}';

    protected $description='[Deprecated] Alias for subscriptions:generate-dues';

    public function handle(): int
    {
        $this->warn('subscriptions:generate is deprecated. Use subscriptions:generate-dues instead.');

        return $this->call('subscriptions:generate-dues', [
            '--year' => $this->option('year'),
            '--month' => $this->option('month'),
        ]);
    }
}