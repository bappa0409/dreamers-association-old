<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DestructiveFinanceRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
        app(SettingService::class)->set('system_reset_enabled', false, 'boolean', 'backup');
    }

    public function test_system_reset_is_throttled_after_three_attempts_per_minute(): void
    {
        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/system/reset', [
                'confirm_reset' => 'RESET',
            ])->assertForbidden();
        }

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertStatus(429);
    }
}