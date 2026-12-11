<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\BackupService;
use App\Services\SystemResetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Throwable;

class SystemResetController extends Controller
{
    public function __construct(
        protected SystemResetService $systemResetService,
        protected BackupService $backupService,
        protected ActivityLogService $activityLogService
    ) {}

    public function store(Request $request)
    {
        if (! $request->user()->isSystemAnalyst()) {
            return response()->json([
                'success' => false,
                'message' => 'Only the System Analyst can run a full financial system reset.',
            ], 403);
        }

        if (! (bool) setting('system_reset_enabled', false)) {
            return response()->json([
                'success' => false,
                'message' => 'Full system reset is disabled in system settings.',
            ], 403);
        }

        $request->validate([
            'confirm_reset' => ['required', Rule::in(['RESET', true, 1, '1'])],
        ]);

        $maintenanceStarted = false;

        try {
            if (! app()->isDownForMaintenance()) {
                Artisan::call('down', ['--retry' => 60]);
                $maintenanceStarted = true;
            }

            $safetyBackupFilename = null;
            $connection = config('database.default');
            $driver = config("database.connections.{$connection}.driver");

            if ($driver === 'mysql') {
                $safetyBackup = $this->backupService->run('pre_reset');

                $safetyBackupFilename = $safetyBackup->filename;

                $this->activityLogService->log(
                    action: 'created',
                    module: 'Backup',
                    description: "Created automatic pre-reset backup: {$safetyBackup->filename}",
                    subject: $safetyBackup
                );
            }

            $summary = $this->systemResetService->resetFinancialData();

            $this->activityLogService->log(
                action: 'reset',
                module: 'Finance',
                description: 'Full financial system reset executed by System Analyst.',
            );

            return response()->json([
                'success' => true,
                'message' => 'Financial data has been reset. Chart of accounts retained with zero opening balances.',
                'data' => array_merge($summary, [
                    'safety_backup' => $safetyBackupFilename,
                ]),
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? trim('Reset failed. '.$e->getMessage())
                    : 'Reset failed.',
            ], 500);
        } finally {
            if ($maintenanceStarted && app()->isDownForMaintenance()) {
                Artisan::call('up');
            }
        }
    }
}