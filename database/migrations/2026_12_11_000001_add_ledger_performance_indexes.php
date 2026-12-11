<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Audit fix: explicit indexes for the two hottest ledger access paths.
 *
 *  - transaction_entries(transaction_id): every ledger join/aggregate goes
 *    from a transaction to its entries. The existing composite index leads
 *    with account_id, so engines that do not auto-index foreign keys
 *    (SQLite, PostgreSQL) scan the whole table per transaction.
 *    Measured at 21.6k transactions: reports/summary 41 s -> 20 ms,
 *    finance/transactions 60 s -> 55 ms.
 *
 *  - transactions(transaction_date, id): the transaction list sorts by
 *    date descending; no existing index leads with transaction_date.
 *    55 ms -> 6 ms on top of the index above.
 *
 * Purely additive; no data or behaviour change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasIndex('transaction_entries', 'transaction_entries_transaction_id_index')) {
            Schema::table('transaction_entries', function (Blueprint $table) {
                $table->index('transaction_id', 'transaction_entries_transaction_id_index');
            });
        }

        if (!Schema::hasIndex('transactions', 'transactions_date_id_index')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->index(['transaction_date', 'id'], 'transactions_date_id_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('transaction_entries', 'transaction_entries_transaction_id_index')) {
            Schema::table('transaction_entries', function (Blueprint $table) {
                $table->dropIndex('transaction_entries_transaction_id_index');
            });
        }

        if (Schema::hasIndex('transactions', 'transactions_date_id_index')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex('transactions_date_id_index');
            });
        }
    }
};
