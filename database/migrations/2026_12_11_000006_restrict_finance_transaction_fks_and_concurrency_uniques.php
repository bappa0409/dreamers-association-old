<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private const FINANCE_TRANSACTION_TABLES = [
        'incomes',
        'expenses',
        'member_shares',
        'subscription_payments',
        'subscription_dues',
        'member_charges',
        'charge_payments',
        'meeting_expenses',
        'tour_expenses',
        'assets',
        'asset_depreciations',
        'teller_transactions',
        'investments',
        'investment_returns',
        'lands',
        'land_disposals',
        'welfare_requests',
    ];

    public function up(): void
    {
        foreach (self::FINANCE_TRANSACTION_TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'finance_transaction_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['finance_transaction_id']);
                $table->foreign('finance_transaction_id')
                    ->references('id')
                    ->on('transactions')
                    ->restrictOnDelete();
            });
        }

        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (
            Schema::hasTable('subscription_payments')
            && ! $this->indexExists('subscription_payments', 'subscription_payments_transaction_reference_unique')
        ) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $table->unique(
                    'transaction_reference',
                    'subscription_payments_transaction_reference_unique'
                );
            });
        }

        if (
            Schema::hasTable('member_subscriptions')
            && ! Schema::hasColumn('member_subscriptions', 'active_member_key')
        ) {
            DB::statement(
                'ALTER TABLE member_subscriptions
                ADD COLUMN active_member_key BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(is_active = 1, member_id, NULL)) STORED,
                ADD UNIQUE INDEX member_subscriptions_one_active_member (active_member_key)'
            );
        }

        if (
            Schema::hasTable('loans')
            && ! Schema::hasColumn('loans', 'outstanding_member_key')
        ) {
            // Pending is excluded so multiple applications per member are allowed;
            // see docs/FINANCE_POLICY_NOTES.md.
            DB::statement(
                "ALTER TABLE loans
                ADD COLUMN outstanding_member_key BIGINT UNSIGNED
                GENERATED ALWAYS AS (
                    IF(status IN ('approved','active','overdue'), member_id, NULL)
                ) STORED,
                ADD UNIQUE INDEX loans_one_outstanding_member (outstanding_member_key)"
            );
        }
    }

    public function down(): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            if (Schema::hasTable('loans') && Schema::hasColumn('loans', 'outstanding_member_key')) {
                Schema::table('loans', function (Blueprint $table) {
                    $table->dropIndex('loans_one_outstanding_member');
                    $table->dropColumn('outstanding_member_key');
                });
            }

            if (Schema::hasTable('member_subscriptions') && Schema::hasColumn('member_subscriptions', 'active_member_key')) {
                Schema::table('member_subscriptions', function (Blueprint $table) {
                    $table->dropIndex('member_subscriptions_one_active_member');
                    $table->dropColumn('active_member_key');
                });
            }

            if ($this->indexExists('subscription_payments', 'subscription_payments_transaction_reference_unique')) {
                Schema::table('subscription_payments', function (Blueprint $table) {
                    $table->dropUnique('subscription_payments_transaction_reference_unique');
                });
            }
        }

        foreach (array_reverse(self::FINANCE_TRANSACTION_TABLES) as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'finance_transaction_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['finance_transaction_id']);
                $table->foreign('finance_transaction_id')
                    ->references('id')
                    ->on('transactions')
                    ->nullOnDelete();
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();

        $result = $connection->select(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [$database, $table, $indexName]
        );

        return $result !== [];
    }
};