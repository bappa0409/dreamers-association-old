<?php

namespace Tests\Feature\Finance;

use App\Models\Meeting;
use App\Models\MeetingExpense;
use App\Models\Tour;
use App\Models\TourExpense;
use App\Models\Transaction;
use Database\Factories\AccountFactory;
use Tests\Support\FinanceTestCase;

class MeetingTourExpenseIdempotencyTest extends FinanceTestCase
{
    public function test_meeting_expense_reuses_the_same_row_and_journal_for_a_client_idempotency_key(): void
    {
        $this->actingAsAnalyst();

        $meeting = Meeting::create([
            'meeting_no' => 'MTG-IDEM-001',
            'title' => 'Finance committee',
            'type' => 'general',
            'meeting_date' => now()->toDateString(),
            'status' => 'scheduled',
        ]);

        $expenseAccount = AccountFactory::new()->create([
            'type' => 'expense',
            'sub_type' => 'operating',
            'is_active' => true,
        ]);
        $paymentAccount = AccountFactory::new()->cash()->create();

        $payload = [
            'category' => 'refreshments',
            'expense_account_id' => $expenseAccount->id,
            'payment_account_id' => $paymentAccount->id,
            'amount' => 250,
            'expense_date' => now()->toDateString(),
            'idempotency_key' => 'client-key-meeting-1',
        ];

        $this->postJson("/api/meetings/{$meeting->id}/expenses", $payload)->assertCreated();
        $this->postJson("/api/meetings/{$meeting->id}/expenses", $payload)->assertCreated();

        $this->assertSame(1, MeetingExpense::count());
        $this->assertSame(1, Transaction::query()->where('type', 'meeting_expense')->count());
    }

    public function test_tour_expense_reuses_the_same_row_and_journal_for_a_client_idempotency_key(): void
    {
        $this->actingAsAnalyst();

        $tour = Tour::create([
            'tour_no' => 'TR-IDEM-001',
            'title' => 'Annual picnic',
            'destination' => 'Cox\'s Bazar',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'ongoing',
        ]);

        $expenseAccount = AccountFactory::new()->create([
            'type' => 'expense',
            'sub_type' => 'operating',
            'is_active' => true,
        ]);
        $paymentAccount = AccountFactory::new()->cash()->create();

        $payload = [
            'category' => 'transport',
            'expense_account_id' => $expenseAccount->id,
            'payment_account_id' => $paymentAccount->id,
            'amount' => 500,
            'expense_date' => now()->toDateString(),
            'idempotency_key' => 'client-key-tour-1',
        ];

        $this->postJson("/api/tours/{$tour->id}/expenses", $payload)->assertCreated();
        $this->postJson("/api/tours/{$tour->id}/expenses", $payload)->assertCreated();

        $this->assertSame(1, TourExpense::count());
        $this->assertSame(1, Transaction::query()->where('type', 'tour_expense')->count());
    }
}