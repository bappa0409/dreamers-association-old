<?php

namespace Tests\Feature\Finance;

use App\Services\AccountingService;
use App\Services\SettingService;
use Database\Factories\AccountFactory;
use Database\Seeders\SettingSeeder;
use Illuminate\Validation\ValidationException;
use Tests\Support\FinanceTestCase;

class AccountingGuardTest extends FinanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingSeeder::class);
    }

    public function test_block_policy_rejects_a_cash_outflow_that_would_go_negative(): void
    {
        app(SettingService::class)->set('cash_balance_policy', 'block', 'select', 'finance');

        $cash = AccountFactory::new()->cash()->create(['opening_balance' => 0]);
        $expense = AccountFactory::new()->create([
            'type' => 'expense',
            'sub_type' => 'operating',
            'is_active' => true,
        ]);

        try {
            app(AccountingService::class)->post([
                'transaction_date' => now()->toDateString(),
                'type' => 'manual_journal',
                'entries' => [
                    ['account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
                    ['account_id' => $cash->id, 'debit' => 0, 'credit' => 100],
                ],
            ]);
            $this->fail('Expected a cash balance guard failure.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entries', $e->errors());
        }
    }

    public function test_allow_policy_permits_negative_cash_balance(): void
    {
        app(SettingService::class)->set('cash_balance_policy', 'allow', 'select', 'finance');

        $cash = AccountFactory::new()->cash()->create(['opening_balance' => 0]);
        $expense = AccountFactory::new()->create([
            'type' => 'expense',
            'sub_type' => 'operating',
            'is_active' => true,
        ]);

        $journal = app(AccountingService::class)->post([
            'transaction_date' => now()->toDateString(),
            'type' => 'manual_journal',
            'entries' => [
                ['account_id' => $expense->id, 'debit' => 50, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 50],
            ],
        ]);

        $this->assertSame('posted', $journal->status);
    }

    public function test_books_closed_through_rejects_older_transaction_dates(): void
    {
        app(SettingService::class)->set(
            'books_closed_through',
            '2026-06-30',
            'date',
            'finance'
        );

        $cash = AccountFactory::new()->cash()->create(['opening_balance' => 1000]);
        $income = AccountFactory::new()->create([
            'type' => 'income',
            'sub_type' => 'misc',
            'is_active' => true,
        ]);

        try {
            app(AccountingService::class)->post([
                'transaction_date' => '2026-06-30',
                'type' => 'manual_journal',
                'entries' => [
                    ['account_id' => $cash->id, 'debit' => 10, 'credit' => 0],
                    ['account_id' => $income->id, 'debit' => 0, 'credit' => 10],
                ],
            ]);
            $this->fail('Expected books-closed rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction_date', $e->errors());
        }

        $journal = app(AccountingService::class)->post([
            'transaction_date' => '2026-07-01',
            'type' => 'manual_journal',
            'entries' => [
                ['account_id' => $cash->id, 'debit' => 10, 'credit' => 0],
                ['account_id' => $income->id, 'debit' => 0, 'credit' => 10],
            ],
        ]);

        $this->assertSame('posted', $journal->status);
    }
}