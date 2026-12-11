<?php

namespace Tests\Feature\Security;

use App\Models\Backup;
use App\Services\BackupService;
use App\Services\SettingService;
use Database\Seeders\SettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\FinanceTestCase;

class BackupImportConfirmationTest extends FinanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingSeeder::class);
        app(SettingService::class)->set('backup_import_enabled', true, 'boolean', 'backup');
    }

    public function test_import_requires_explicit_confirmation(): void
    {
        $this->actingAsAnalyst();
        Storage::fake('local');

        $file = UploadedFile::fake()->create('restore.sql', 10, 'application/sql');

        $this->postJson('/api/backups/import', [
            'file' => $file,
        ])->assertStatus(422);
    }

    public function test_import_rejects_non_import_confirmation_values(): void
    {
        $this->actingAsAnalyst();
        Storage::fake('local');

        $file = UploadedFile::fake()->create('restore.sql', 10, 'application/sql');

        foreach ([true, 1, '1'] as $invalid) {
            $this->postJson('/api/backups/import', [
                'file' => $file,
                'confirm_import' => $invalid,
            ])->assertStatus(422);
        }
    }

    public function test_import_releases_maintenance_mode_when_restore_fails(): void
    {
        Artisan::call('up');
        $this->actingAsAnalyst();

        $this->mock(BackupService::class, function ($mock) {
            $mock->shouldReceive('run')
                ->once()
                ->andReturn(Backup::create([
                    'filename' => 'pre_import_test.sql',
                    'disk' => 'local',
                    'path' => 'backups/pre_import_test.sql',
                    'type' => 'pre_import',
                    'status' => 'completed',
                ]));
            $mock->shouldReceive('import')
                ->once()
                ->andThrow(new RuntimeException('Database import failed.'));
        });

        Storage::fake('local');
        $path = Storage::disk('local')->path('backups/tmp/test.sql');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "SELECT 1;\n");

        $file = new UploadedFile(
            $path,
            'restore.sql',
            'application/sql',
            null,
            true
        );

        $this->postJson('/api/backups/import', [
            'file' => $file,
            'confirm_import' => 'IMPORT',
        ])->assertStatus(500);

        $this->assertFalse(app()->isDownForMaintenance());
    }
}