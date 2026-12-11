<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('transaction_entries', function (Blueprint $table) {
            $table->check(
                'debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0)',
                'transaction_entries_debit_credit_check'
            );
        });
    }

    public function down(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('transaction_entries', function (Blueprint $table) {
            $table->dropCheck('transaction_entries_debit_credit_check');
        });
    }
};