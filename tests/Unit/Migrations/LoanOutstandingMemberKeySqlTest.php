<?php

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
class LoanOutstandingMemberKeySqlTest extends TestCase
{
    private const MIGRATION = '2026_12_11_000006_restrict_finance_transaction_fks_and_concurrency_uniques.php';

    public function test_outstanding_member_key_sql_excludes_pending_and_covers_active_statuses(): void
    {
        $path = database_path('migrations/'.self::MIGRATION);
        $this->assertFileExists($path);

        $sql = file_get_contents($path);
        $this->assertIsString($sql);

        $this->assertStringContainsString(
            "IF(status IN ('approved','active','overdue'), member_id, NULL)",
            $sql
        );
        $this->assertStringNotContainsString("'pending','approved'", $sql);
    }
}