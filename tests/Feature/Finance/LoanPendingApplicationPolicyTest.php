<?php

namespace Tests\Feature\Finance;

use App\Models\Loan;
use App\Services\LoanService;
use Database\Seeders\SettingSeeder;
use Tests\Support\FinanceTestCase;

/**
 * Multiple pending applications per member (aligned with migration 000006 excluding pending
 * from outstanding_member_key). See docs/FINANCE_POLICY_NOTES.md.
 */
class LoanPendingApplicationPolicyTest extends FinanceTestCase
{
    public function test_application_allows_multiple_pending_requests_for_same_member(): void
    {
        $this->seed(SettingSeeder::class);

        $member = $this->activeMember(['status' => 'active']);
        $user = $this->actingAsAnalyst();

        $service = app(LoanService::class);

        $first = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 1000,
        ], $user->id);

        $second = $service->createRequest([
            'member_id' => $member->id,
            'requested_amount' => 500,
        ], $user->id);

        $this->assertSame('pending', $first->status);
        $this->assertSame('pending', $second->status);
        $this->assertSame(2, Loan::where('member_id', $member->id)->where('status', 'pending')->count());
    }
}