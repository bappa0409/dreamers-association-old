<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_shares', function (Blueprint $table) {
            $table->dropForeign(['member_id']);
            $table->foreign('member_id')
                ->references('id')
                ->on('members')
                ->restrictOnDelete();
        });

        Schema::table('transaction_entries', function (Blueprint $table) {
            $table->dropForeign(['transaction_id']);
            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transaction_entries', function (Blueprint $table) {
            $table->dropForeign(['transaction_id']);
            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();
        });

        Schema::table('member_shares', function (Blueprint $table) {
            $table->dropForeign(['member_id']);
            $table->foreign('member_id')
                ->references('id')
                ->on('members')
                ->cascadeOnDelete();
        });
    }
};