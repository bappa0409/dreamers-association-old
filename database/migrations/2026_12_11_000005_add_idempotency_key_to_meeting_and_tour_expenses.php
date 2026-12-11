<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_expenses', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->after('expense_no');
            $table->unique(['meeting_id', 'idempotency_key'], 'meeting_expenses_meeting_idempotency_unique');
        });

        Schema::table('tour_expenses', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->after('expense_no');
            $table->unique(['tour_id', 'idempotency_key'], 'tour_expenses_tour_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tour_expenses', function (Blueprint $table) {
            $table->dropUnique('tour_expenses_tour_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });

        Schema::table('meeting_expenses', function (Blueprint $table) {
            $table->dropUnique('meeting_expenses_meeting_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};