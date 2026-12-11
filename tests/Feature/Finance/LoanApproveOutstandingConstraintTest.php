<?php

namespace Tests\Feature\Finance;

use App\Models\Loan;
use App\Services\LoanService;
use Database\Seeders\SettingSeeder;
use Illuminate\Validation\ValidationException;
use Tests\Support\FinanceTestCase;

class LoanApproveOutstandingConstraintTest extends FinanceTestCase
{
    public function test_can_approve_pending_loan_when_no_other_outstanding_loan(): void
    {
        $this->seed(SettingSeeder::class);

        $member = $this->activeMember(['status' => 'active']);
        $user = $this->actingAsAnalyst();

        $service = app(LoanService::class);

        $loan = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 5000,
        ], $user->id);

        $approved = $service->finalizeApproval($loan, [
            'approved_amount' => 5000,
            'interest_rate' => 10,
            'duration_months' => 12,
        ], $user->id);

        $this->assertSame('approved', $approved->status);
        $this->assertEquals(5000.0, (float) $approved->approved_amount);
    }

    public function test_second_pending_cannot_be_approved_while_another_loan_is_outstanding(): void
    {
        $this->seed(SettingSeeder::class);

        $member = $this->activeMember(['status' => 'active']);
        $user = $this->actingAsAnalyst();

        $service = app(LoanService::class);

        $first = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 5000,
        ], $user->id);

        $second = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 3000,
        ], $user->id);

        $service->finalizeApproval($first, [
            'approved_amount' => 5000,
            'interest_rate' => 10,
            'duration_months' => 12,
        ], $user->id);

        $this->expectException(ValidationException::class);

        try {
            $service->finalizeApproval($second, [
                'approved_amount' => 3000,
                'interest_rate' => 10,
                'duration_months' => 12,
            ], $user->id);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('member_id', $e->errors());
            throw $e;
        }
    }

    public function test_approving_one_pending_leaves_sibling_pending_unchanged(): void
    {
        $this->seed(SettingSeeder::class);

        $member = $this->activeMember(['status' => 'active']);
        $user = $this->actingAsAnalyst();

        $service = app(LoanService::class);

        $first = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 5000,
        ], $user->id);

        $second = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 3000,
        ], $user->id);

        $service->finalizeApproval($first, [
            'approved_amount' => 5000,
            'interest_rate' => 10,
            'duration_months' => 12,
        ], $user->id);

        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame(1, Loan::where('member_id', $member->id)->where('status', 'approved')->count());
        $this->assertSame(1, Loan::where('member_id', $member->id)->where('status', 'pending')->count());
    }
}