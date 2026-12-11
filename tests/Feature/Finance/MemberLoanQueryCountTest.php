<?php

namespace Tests\Feature\Finance;

use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberLoanQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private function queriesFor(Member $member): int
    {
        Sanctum::actingAs($member->user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/member/loans?per_page=50')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_member_loan_list_query_count_does_not_grow_with_loans(): void
    {
        $member = Member::factory()->create();
        Loan::factory()->count(3)->create(['member_id' => $member->id]);
        $few = $this->queriesFor($member);

        Loan::factory()->count(20)->create(['member_id' => $member->id]);
        $many = $this->queriesFor($member);

        // first request also warms caches, so allow fewer; it must never grow with loan count
        $this->assertLessThanOrEqual($few, $many, "N+1 regression: {$few} queries for 3 loans, {$many} for 23");
    }

    public function test_paid_total_still_reflects_repayments(): void
    {
        $member = Member::factory()->create();
        $loan = Loan::factory()->create(['member_id' => $member->id]);

        $this->assertEquals(0.0, $loan->paid_total);

        LoanRepayment::factory()->create([
            'loan_id' => $loan->id, 'principal_amount' => 400, 'interest_amount' => 100, 'total_amount' => 500,
        ]);

        $this->assertEquals(500.0, $loan->fresh()->paid_total);
        $this->assertEquals(400.0, $loan->fresh()->paid_principal);
        $this->assertEquals(100.0, $loan->fresh()->paid_interest);
        $fromEager = Loan::withSum('repayments as paid_total', 'total_amount')->find($loan->id);
        $this->assertEquals(500.0, $fromEager->paid_total);
    }
}
