<?php

namespace Tests\Feature\Finance;

use App\Models\Account;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TellerTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountingService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TellerAndRoundingGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class, AccountSeeder::class]);
    }

    private function acct(string $sub): Account
    {
        return Account::where('sub_type', $sub)->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function teller(): User
    {
        $role = Role::where('name', 'teller')->first();
        $u = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $u->roles()->attach($role->id);
        Sanctum::actingAs($u);

        return $u;
    }

    /** @return array<int,array{0:string}> */
    public static function systemControlledSubTypes(): array
    {
        return [['subscription_income'], ['fine_income'], ['loan_interest_income'], ['member_equity'], ['receivable'], ['member_loan_receivable']];
    }

    /** @dataProvider systemControlledSubTypes */
    #[\PHPUnit\Framework\Attributes\DataProvider('systemControlledSubTypes')]
    public function test_teller_cannot_post_to_system_controlled_accounts(string $sub): void
    {
        $this->teller();
        $a = Account::where('sub_type', $sub)->where('is_active', true)->first();
        if (!$a) {
            $this->markTestSkipped("no active $sub account in seed");
        }

        $receive = $this->postJson('/api/teller/receive', ['cash_account_id' => $this->acct('cash')->id, 'counter_account_id' => $a->id, 'amount' => 100]);
        $payment = $this->postJson('/api/teller/payment', ['cash_account_id' => $this->acct('cash')->id, 'counter_account_id' => $a->id, 'amount' => 100]);

        $this->assertSame(422, $receive->getStatusCode(), "receive into $sub must be rejected");
        $this->assertSame(422, $payment->getStatusCode(), "payment to $sub must be rejected");
        $this->assertSame(0, TellerTransaction::count());
    }

    public function test_teller_can_still_use_ordinary_accounts(): void
    {
        $this->teller();

        $this->postJson('/api/teller/receive', [
            'cash_account_id' => $this->acct('cash')->id,
            'counter_account_id' => $this->acct('other_income')->id,
            'amount' => 500,
        ])->assertSuccessful();
    }

    public function test_replayed_idempotency_key_returns_original_and_posts_once(): void
    {
        $this->teller();
        $payload = [
            'cash_account_id' => $this->acct('cash')->id,
            'counter_account_id' => $this->acct('other_income')->id,
            'amount' => 1000,
            'idempotency_key' => 'form-open-7f3a',
        ];

        $first = $this->postJson('/api/teller/receive', $payload);
        $second = $this->postJson('/api/teller/receive', $payload);

        $first->assertSuccessful();
        $second->assertSuccessful();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, TellerTransaction::count());
        $this->assertSame(1, Transaction::where('type', 'teller_receive')->count());
    }

    public function test_without_a_key_behaviour_is_unchanged(): void
    {
        $this->teller();
        $payload = ['cash_account_id' => $this->acct('cash')->id, 'counter_account_id' => $this->acct('other_income')->id, 'amount' => 10];

        $this->postJson('/api/teller/receive', $payload)->assertSuccessful();
        $this->postJson('/api/teller/receive', $payload)->assertSuccessful();
        $this->assertSame(2, TellerTransaction::count());
    }

    /** @return array<string,array{0:string}> */
    public static function roundingModes(): array
    {
        return [['nearest'], ['up'], ['down']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roundingModes')]
    public function test_exact_two_decimal_amounts_are_never_altered_by_rounding_mode(string $mode): void
    {
        Setting::where('key', 'rounding_mode')->update(['value' => $mode]);
        Cache::flush();

        foreach ([1.10, 0.29, 0.57, 4.35, 8.20, 19.99, 1050.10, 2.30, 999999.99, 1000.00] as $v) {
            $this->assertSame(round($v, 2), round(app_round($v), 2), "$v altered under $mode");
        }
    }

    public function test_directional_rounding_still_works_for_true_fractions(): void
    {
        Setting::where('key', 'rounding_mode')->update(['value' => 'up']);
        Cache::flush();
        $this->assertEquals(10.01, app_round(10.001));

        Setting::where('key', 'rounding_mode')->update(['value' => 'down']);
        Cache::flush();
        $this->assertEquals(10.00, app_round(10.009));
    }

    public function test_ledger_stores_exact_amount_under_rounding_down(): void
    {
        Setting::where('key', 'rounding_mode')->update(['value' => 'down']);
        Cache::flush();
        $cash = $this->acct('cash');
        $inc = $this->acct('other_income');

        $tx = app(AccountingService::class)->post([
            'idempotency_key' => 'reg:round:1', 'transaction_date' => now()->toDateString(),
            'type' => 'manual_journal', 'source_module' => 'manual', 'description' => 'rounding regression',
            'user_id' => User::factory()->create()->id,
            'entries' => [
                ['account_id' => $cash->id, 'debit' => 1050.10, 'credit' => 0],
                ['account_id' => $inc->id, 'debit' => 0, 'credit' => 1050.10],
            ],
        ]);

        $this->assertEquals(1050.10, (float) $tx->entries->firstWhere('account_id', $cash->id)->debit);
    }

    public function test_ledger_performance_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('transaction_entries', 'transaction_entries_transaction_id_index'));
        $this->assertTrue(Schema::hasIndex('transactions', 'transactions_date_id_index'));
    }
}
