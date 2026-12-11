<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Wipes ledger and finance subsidiary data. Chart-of-accounts rows are kept;
 * opening balances are zeroed.
 */
class SystemResetService
{
    /**
     * Child tables first. Only existing tables are touched.
     *
     * @var array<int, string>
     */
    private const FINANCIAL_TABLES = [
        'transaction_entries',
        'approval_steps',
        'loan_repayments',
        'subscription_payments',
        'charge_payments',
        'asset_depreciations',
        'investment_returns',
        'land_disposals',
        'land_valuations',
        'land_documents',
        'welfare_request_histories',
        'welfare_documents',
        'member_exit_items',
        'meeting_expenses',
        'tour_expenses',
        'teller_transactions',
        'teller_closings',
        'transactions',
        'subscription_dues',
        'member_subscriptions',
        'member_charges',
        'loans',
        'member_shares',
        'incomes',
        'expenses',
        'assets',
        'investments',
        'lands',
        'welfare_requests',
        'welfare_fund_allocations',
        'welfare_funds',
        'member_exits',
        'approval_requests',
        'number_sequences',
    ];

    public function __construct(
        protected FinanceDashboardService $financeDashboardService,
        protected MemberDashboardService $memberDashboardService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resetFinancialData(): array
    {
        if (! app()->environment(['local', 'staging', 'production', 'testing'])) {
            throw new RuntimeException('Financial reset is not allowed in this environment.');
        }

        return DB::transaction(function () {
            $deleted = [];

            Schema::disableForeignKeyConstraints();

            try {
                foreach (self::FINANCIAL_TABLES as $table) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }

                    $count = DB::table($table)->count();
                    DB::table($table)->delete();
                    $deleted[$table] = $count;
                }

                $accountsZeroed = 0;

                if (Schema::hasTable('accounts')) {
                    $accountsZeroed = Account::query()->update([
                        'opening_balance' => 0,
                    ]);
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }

            $this->forgetCaches();

            return [
                'tables_cleared' => $deleted,
                'accounts_zeroed' => $accountsZeroed,
            ];
        });
    }

    public function forgetCaches(): void
    {
        $this->financeDashboardService->forgetCache();
        $this->memberDashboardService->forgetFinancialCache();
        Cache::flush();
    }
}