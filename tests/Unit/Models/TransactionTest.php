<?php

namespace Tests\Unit\Models;

use Database\Factories\AccountFactory;
use Database\Factories\TransactionEntryFactory;
use Database\Factories\TransactionFactory;
use Illuminate\Validation\ValidationException;
use Tests\Support\FinanceTestCase;

class TransactionTest extends FinanceTestCase
{
    public function test_is_reversed_is_false_when_no_reversed_at(): void
    {
        $transaction = TransactionFactory::new()->create();

        $this->assertFalse($transaction->is_reversed);
    }

    public function test_is_reversed_is_true_once_reversed_at_is_set(): void
    {
        $transaction = TransactionFactory::new()->create([
            'reversed_at' => now(),
        ]);

        $this->assertTrue($transaction->is_reversed);
    }

    public function test_transaction_has_many_entries(): void
    {
        $transaction = TransactionFactory::new()->create();
        $account = AccountFactory::new()->cash()->create();

        TransactionEntryFactory::new()->debit(100)->create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
        ]);

        TransactionEntryFactory::new()->credit(100)->create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
        ]);

        $this->assertCount(2, $transaction->entries);
    }

    public function test_posted_journal_rejects_a_rewrite_and_a_delete(): void
    {
        $transaction = TransactionFactory::new()->create([
            'description' => 'Original',
        ]);

        try {
            $transaction->update(['description' => 'Rewritten']);
            $this->fail('A posted journal accepted a description change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction', $e->errors());
        }

        $this->assertSame('Original', $transaction->fresh()->description);

        $this->expectException(ValidationException::class);
        $transaction->delete();
    }

    public function test_posted_journal_still_accepts_reversal_metadata(): void
    {
        $transaction = TransactionFactory::new()->create();
        $reversal = TransactionFactory::new()->create(['type' => 'journal_reversal']);

        $transaction->update([
            'reversal_transaction_id' => $reversal->id,
            'reversed_by' => $transaction->created_by,
            'reversed_at' => now(),
            'cancel_reason' => 'Wrong account',
        ]);

        $this->assertSame($reversal->id, $transaction->fresh()->reversal_transaction_id);
    }

    public function test_draft_journal_can_still_be_edited(): void
    {
        $transaction = TransactionFactory::new()->draft()->create();

        $transaction->update([
            'description' => 'Still a draft',
            'status' => 'posted',
            'posted_at' => now(),
        ]);

        $this->assertSame('posted', $transaction->fresh()->status);
    }

    public function test_draft_journal_with_entries_cannot_be_deleted_while_lines_exist(): void
    {
        $transaction = TransactionFactory::new()->draft()->create();
        $account = AccountFactory::new()->cash()->create();

        TransactionEntryFactory::new()->debit(100)->create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
        ]);

        try {
            $transaction->delete();
            $this->fail('Deleting a journal with ledger lines should be blocked.');
        } catch (\Throwable $e) {
            $this->assertTrue(true);
        }

        $this->assertModelExists($transaction);
    }

    public function test_posted_ledger_line_cannot_be_rewritten_or_deleted(): void
    {
        $transaction = TransactionFactory::new()->create();
        $account = AccountFactory::new()->cash()->create();
        $entry = TransactionEntryFactory::new()->debit(100)->create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
        ]);

        try {
            $entry->update(['debit' => 50]);
            $this->fail('A posted ledger line accepted an amount change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entry', $e->errors());
        }

        $this->assertEquals(100, (float) $entry->fresh()->debit);

        $this->expectException(ValidationException::class);
        $entry->delete();
    }
}
