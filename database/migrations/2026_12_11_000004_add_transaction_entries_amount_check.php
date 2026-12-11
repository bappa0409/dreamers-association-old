<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'transaction_entries';

    private const CONSTRAINT = 'transaction_entries_debit_credit_check';

    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (! Schema::hasTable(self::TABLE) || $this->checkConstraintExists(self::CONSTRAINT)) {
            return;
        }

        DB::statement(
            'ALTER TABLE '.self::TABLE.'
            ADD CONSTRAINT '.self::CONSTRAINT.'
            CHECK (
                debit >= 0
                AND credit >= 0
                AND NOT (debit > 0 AND credit > 0)
            )'
        );
    }

    public function down(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (! Schema::hasTable(self::TABLE) || ! $this->checkConstraintExists(self::CONSTRAINT)) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mariadb') {
            DB::statement(
                'ALTER TABLE '.self::TABLE.' DROP CONSTRAINT '.self::CONSTRAINT
            );

            return;
        }

        DB::statement(
            'ALTER TABLE '.self::TABLE.' DROP CHECK '.self::CONSTRAINT
        );
    }

    private function checkConstraintExists(string $constraintName): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();

        $result = $connection->select(
            'SELECT 1 FROM information_schema.table_constraints
             WHERE table_schema = ? AND table_name = ? AND constraint_name = ? AND constraint_type = ?
             LIMIT 1',
            [$database, self::TABLE, $constraintName, 'CHECK']
        );

        return $result !== [];
    }
};