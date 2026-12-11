<?php

namespace Tests\Feature\Finance;

use App\Models\Loan;
use Database\Factories\MemberFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Exercises migration 000006 generated column on MySQL/MariaDB only.
 * Skipped under default PHPUnit (SQLite in-memory).
 */
class LoanOutstandingMemberKeyMariaDbTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Requires MySQL/MariaDB driver (outstanding_member_key generated column).');
        }

        if (! Schema::hasColumn('loans', 'outstanding_member_key')) {
            $this->markTestSkipped('loans.outstanding_member_key not present; run migration 2026_12_11_000006.');
        }
    }

    public function test_multiple_pending_rows_have_null_outstanding_member_key(): void
    {
        $member = MemberFactory::new()->create();

        Loan::query()->create([
            'loan_no' => 'LN-TEST-000001',
            'member_id' => $member->id,
            'requested_amount' => 1000,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        Loan::query()->create([
            'loan_no' => 'LN-TEST-000002',
            'member_id' => $member->id,
            'requested_amount' => 2000,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $keys = DB::table('loans')
            ->where('member_id', $member->id)
            ->pluck('outstanding_member_key');

        $this->assertCount(2, $keys);
        foreach ($keys as $key) {
            $this->assertNull($key);
        }
    }

    public function test_database_rejects_second_approved_loan_for_same_member(): void
    {
        $member = MemberFactory::new()->create();

        $first = Loan::query()->create([
            'loan_no' => 'LN-TEST-000010',
            'member_id' => $member->id,
            'requested_amount' => 5000,
            'approved_amount' => 5000,
            'request_date' => now()->toDateString(),
            'status' => 'approved',
        ]);

        $second = Loan::query()->create([
            'loan_no' => 'LN-TEST-000011',
            'member_id' => $member->id,
            'requested_amount' => 3000,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $this->assertSame($member->id, (int) DB::table('loans')->where('id', $first->id)->value('outstanding_member_key'));

        $this->expectException(QueryException::class);

        DB::table('loans')
            ->where('id', $second->id)
            ->update(['status' => 'approved', 'approved_amount' => 3000]);
    }

    public function test_pending_to_approved_transition_sets_outstanding_member_key(): void
    {
        $member = MemberFactory::new()->create();

        $loan = Loan::query()->create([
            'loan_no' => 'LN-TEST-000020',
            'member_id' => $member->id,
            'requested_amount' => 4000,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $this->assertNull(
            DB::table('loans')->where('id', $loan->id)->value('outstanding_member_key')
        );

        DB::table('loans')
            ->where('id', $loan->id)
            ->update(['status' => 'approved', 'approved_amount' => 4000]);

        $this->assertSame(
            $member->id,
            (int) DB::table('loans')->where('id', $loan->id)->value('outstanding_member_key')
        );
    }
}