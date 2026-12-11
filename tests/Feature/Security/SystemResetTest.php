<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\SettingService;
use Database\Factories\AccountFactory;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
        app(SettingService::class)->set('system_reset_enabled', true, 'boolean', 'backup');
    }

    public function test_only_system_analyst_can_reset_financial_data(): void
    {
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach($adminRole->id);
        Sanctum::actingAs($admin);

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertForbidden();

        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        $cash = AccountFactory::new()->cash()->create(['opening_balance' => 500]);
        $income = AccountFactory::new()->create([
            'type' => 'income',
            'sub_type' => 'misc',
            'is_active' => true,
        ]);

        app(AccountingService::class)->post([
            'transaction_date' => now()->toDateString(),
            'type' => 'manual_journal',
            'entries' => [
                ['account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $income->id, 'debit' => 0, 'credit' => 100],
            ],
        ]);

        $this->assertSame(1, Transaction::count());

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(0, Transaction::count());
        $this->assertEquals(0, (float) $cash->fresh()->opening_balance);
    }

    public function test_reset_is_blocked_when_disabled_in_settings(): void
    {
        app(SettingService::class)->set('system_reset_enabled', false, 'boolean', 'backup');

        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertForbidden();
    }
}