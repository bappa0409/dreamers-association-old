<?php

namespace Tests\Feature\Security;

use App\Console\Commands\PruneActivityLogs;
use App\Models\ActivityLog;
use App\Services\SettingService;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_skips_financial_modules_and_respects_zero_retention(): void
    {
        $this->seed(SettingSeeder::class);
        ActivityLog::query()->delete();

        $staleAt = now()->subMonths(8);

        foreach (
            [
                ['module' => 'Project', 'action' => 'created', 'description' => 'old general'],
                ['module' => 'Income', 'action' => 'posted', 'description' => 'old finance'],
            ] as $row
        ) {
            $log = ActivityLog::create([
                'action' => $row['action'],
                'module' => $row['module'],
                'description' => $row['description'],
            ]);
            $log->forceFill([
                'created_at' => $staleAt,
                'updated_at' => $staleAt,
            ])->saveQuietly();
        }

        $this->artisan('activity-log:prune')->assertSuccessful();
        $this->assertSame(2, ActivityLog::count());

        app(SettingService::class)->set(
            'activity_log_retention_months',
            6,
            'integer',
            'general'
        );

        $this->artisan('activity-log:prune')->assertSuccessful();

        $this->assertSame(0, ActivityLog::where('module', 'Project')->count());
        $this->assertSame(1, ActivityLog::where('module', 'Income')->count());
    }
}