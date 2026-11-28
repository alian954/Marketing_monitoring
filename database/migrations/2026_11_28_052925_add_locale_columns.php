<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 8)->nullable()->after('email');
        });

        foreach (['client_report_shares', 'client_report_schedules', 'status_pages'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('locale', 8)->default('zh_TW');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['client_report_shares', 'client_report_schedules', 'status_pages'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('locale');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
