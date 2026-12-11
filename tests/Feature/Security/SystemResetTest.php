<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WelfareFund;
use App\Services\AccountingService;
use App\Services\SettingService;
use Database\Factories\AccountFactory;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    public function test_reset_rejects_non_reset_confirmation_values(): void
    {
        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        foreach ([true, 1, '1'] as $invalid) {
            $this->postJson('/api/system/reset', [
                'confirm_reset' => $invalid,
            ])->assertStatus(422);
        }
    }

    public function test_reset_preserves_welfare_fund_master_data(): void
    {
        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        $expense = AccountFactory::new()->create([
            'type' => 'expense',
            'sub_type' => 'misc',
            'is_active' => true,
        ]);

        WelfareFund::query()->create([
            'code' => 'WF-GENERAL',
            'name' => 'General welfare',
            'expense_account_id' => $expense->id,
            'is_active' => true,
        ]);

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertOk();

        $this->assertSame(1, WelfareFund::count());
        $this->assertSame('WF-GENERAL', WelfareFund::first()->code);
    }

    public function test_reset_does_not_flush_unrelated_cache_keys(): void
    {
        $analystRole = Role::where('name', 'system_analyst')->firstOrFail();
        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach($analystRole->id);
        Sanctum::actingAs($analyst);

        Cache::put('unrelated:cache:entry', 'keep', 3600);
        Cache::put('loan:statistics', 'stale', 3600);

        $this->postJson('/api/system/reset', [
            'confirm_reset' => 'RESET',
        ])->assertOk();

        $this->assertSame('keep', Cache::get('unrelated:cache:entry'));
        $this->assertNull(Cache::get('loan:statistics'));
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