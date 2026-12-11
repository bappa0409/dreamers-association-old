<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * @deprecated Scheduler uses subscriptions:generate-dues and subscriptions:apply-fines separately.
 */
class ProcessMonthlySubscriptions extends Command
{
    protected $signature='subscriptions:process';

    protected $description='[Deprecated] Runs subscriptions:generate-dues then subscriptions:apply-fines';

    public function handle(): int
    {
        $this->warn(
            'subscriptions:process is deprecated. Schedule subscriptions:generate-dues and subscriptions:apply-fines instead.'
        );

        $failed = $this->call('subscriptions:generate-dues') !== self::SUCCESS;

        if ($this->call('subscriptions:apply-fines') !== self::SUCCESS) {
            $failed = true;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}