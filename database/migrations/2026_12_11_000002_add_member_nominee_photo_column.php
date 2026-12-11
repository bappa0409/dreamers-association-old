<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NomineeService already writes member_nominees.photo. The create-table
 * migration never added the column, so a photo upload could not be saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('member_nominees', 'photo')) {
            Schema::table('member_nominees', function (Blueprint $table) {
                $table->string('photo')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('member_nominees', 'photo')) {
            Schema::table('member_nominees', function (Blueprint $table) {
                $table->dropColumn('photo');
            });
        }
    }
};
