<?php

namespace Tests\Feature\Finance;

use App\Models\Income;
use App\Services\IncomeService;
use Database\Factories\TransactionFactory;
use Illuminate\Validation\ValidationException;
use Tests\Support\FinanceTestCase;

class PostedIncomeAttributionTest extends FinanceTestCase
{
    public function test_posted_income_rejects_a_member_change_and_keeps_the_description_editable(): void
    {
        $cash = $this->account('cash', 'asset');
        $incomeAccount = $this->account('other_income', 'income');
        $original = $this->activeMember();
        $other = $this->activeMember();
        $journal = TransactionFactory::new()->create(['type' => 'income']);

        $income = Income::create([
            'income_no' => 'INC-TEST-1',
            'member_id' => $original->id,
            'income_account_id' => $incomeAccount->id,
            'receive_account_id' => $cash->id,
            'amount' => 500,
            'income_date' => now()->toDateString(),
            'description' => 'Donation',
            'finance_transaction_id' => $journal->id,
            'status' => 'posted',
        ]);

        try {
            app(IncomeService::class)->update($income, ['member_id' => $other->id]);
            $this->fail('Posted income accepted a member change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('member_id', $e->errors());
        }

        $this->assertSame($original->id, $income->fresh()->member_id);

        $updated = app(IncomeService::class)->update($income->fresh(), [
            'description' => 'Donation, note added',
        ]);

        $this->assertSame('Donation, note added', $updated->description);
        $this->assertSame($original->id, $updated->member_id);
    }

    public function test_unposted_income_can_still_change_member(): void
    {
        $cash = $this->account('cash', 'asset');
        $incomeAccount = $this->account('other_income', 'income');
        $original = $this->activeMember();
        $other = $this->activeMember();

        $income = Income::create([
            'income_no' => 'INC-TEST-2',
            'member_id' => $original->id,
            'income_account_id' => $incomeAccount->id,
            'receive_account_id' => $cash->id,
            'amount' => 100,
            'income_date' => now()->toDateString(),
            'status' => 'pending_approval',
        ]);

        $updated = app(IncomeService::class)->update($income, [
            'member_id' => $other->id,
        ]);

        $this->assertSame($other->id, $updated->member_id);
    }
}
