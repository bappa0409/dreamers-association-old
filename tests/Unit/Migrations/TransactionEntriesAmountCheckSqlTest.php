<?php

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
class TransactionEntriesAmountCheckSqlTest extends TestCase
{
    private const MIGRATION = '2026_12_11_000004_add_transaction_entries_amount_check.php';

    public function test_migration_uses_db_statement_check_constraint_named_transaction_entries_debit_credit_check(): void
    {
        $path = database_path('migrations/'.self::MIGRATION);
        $this->assertFileExists($path);

        $content = file_get_contents($path);
        $this->assertIsString($content);

        $this->assertStringContainsString('transaction_entries_debit_credit_check', $content);
        $this->assertStringContainsString('DB::statement', $content);
        $this->assertStringContainsString('debit >= 0', $content);
        $this->assertStringContainsString('DROP CONSTRAINT', $content);
        $this->assertStringContainsString('DROP CHECK', $content);
        $this->assertStringNotContainsString('->check(', $content);
    }
}