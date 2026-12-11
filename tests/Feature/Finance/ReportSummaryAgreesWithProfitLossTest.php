<?php

namespace Tests\Feature\Finance;

use App\Services\AccountingService;
use App\Services\ProfitLossService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Tests\Support\FinanceTestCase;

/**
 * ReportService::summary() finance totals must follow income and expense
 * account movements, the same basis as Profit & Loss. Subscription dues
 * and income reversals are not transactions.type income/expense.
 */
class ReportSummaryAgreesWithProfitLossTest extends FinanceTestCase
{
    public function test_summary_finance_matches_profit_and_loss_including_dues_and_reversals(): void
    {
        $user = $this->actingAsAnalyst();
        $cash = $this->account('cash', 'asset');
        $receivable = $this->account('receivable', 'asset');
        $subscriptionIncome = $this->account('subscription_income', 'income');
        $otherIncome = $this->account('other_income', 'income');
        $expense = $this->account('other_expense', 'expense');

        $accounting = app(AccountingService::class);
        $today = now()->toDateString();

        $accounting->post([
            'idempotency_key' => 'test:due:1',
            'transaction_date' => $today,
            'type' => 'subscription_due',
            'source_module' => 'subscription_due',
            'description' => 'Monthly due',
            'user_id' => $user->id,
            'entries' => [
                ['account_id' => $receivable->id, 'debit' => 1000, 'credit' => 0],
                ['account_id' => $subscriptionIncome->id, 'debit' => 0, 'credit' => 1000],
            ],
        ]);

        $accounting->post([
            'idempotency_key' => 'test:income:1',
            'transaction_date' => $today,
            'type' => 'income',
            'source_module' => 'income',
            'description' => 'Donation',
            'user_id' => $user->id,
            'entries' => [
                ['account_id' => $cash->id, 'debit' => 500, 'credit' => 0],
                ['account_id' => $otherIncome->id, 'debit' => 0, 'credit' => 500],
            ],
        ]);

        $accounting->post([
            'idempotency_key' => 'test:income:1:reversal',
            'transaction_date' => $today,
            'type' => 'income_reversal',
            'source_module' => 'income',
            'description' => 'Donation cancelled',
            'user_id' => $user->id,
            'entries' => [
                ['account_id' => $otherIncome->id, 'debit' => 500, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 500],
            ],
        ]);

        $accounting->post([
            'idempotency_key' => 'test:expense:1',
            'transaction_date' => $today,
            'type' => 'expense',
            'source_module' => 'expense',
            'description' => 'Office',
            'user_id' => $user->id,
            'entries' => [
                ['account_id' => $expense->id, 'debit' => 200, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 200],
            ],
        ]);

        // SQLite stores DATE columns as 'Y-m-d 00:00:00'. An inclusive end of
        // the same calendar day ('<= Y-m-d') drops those rows, and Profit &
        // Loss uses the same bound. The next calendar day keeps both reports
        // on one period without posting anything on that day.
        $to = now()->addDay()->toDateString();

        $request = Request::create('/api/reports/summary', 'GET', [
            'from' => $today,
            'to' => $to,
        ]);

        $summary = app(ReportService::class)->summary($request);
        $profitLoss = app(ProfitLossService::class)->report([
            'from' => $today,
            'to' => $to,
        ]);

        $this->assertSame(4, $summary['finance']['transactions']);
        $this->assertEquals(
            $profitLoss['summary']['total_income'],
            $summary['finance']['income']
        );
        $this->assertEquals(
            $profitLoss['summary']['total_expense'],
            $summary['finance']['expense']
        );
        $this->assertEquals(
            $profitLoss['summary']['net_surplus'],
            $summary['finance']['net']
        );
        $this->assertEquals(1000.0, $summary['finance']['income']);
        $this->assertEquals(200.0, $summary['finance']['expense']);
        $this->assertEquals(800.0, $summary['finance']['net']);
    }
}
