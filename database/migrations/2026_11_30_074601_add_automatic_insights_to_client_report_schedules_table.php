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
        Schema::table('client_report_schedules', function (Blueprint $table) {
            $table->boolean('auto_generate_insight')->default(false)->after('locale');
        });

        Schema::table('client_marketing_insights', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false)->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_marketing_insights', function (Blueprint $table) {
            $table->dropColumn('is_automatic');
        });

        Schema::table('client_report_schedules', function (Blueprint $table) {
            $table->dropColumn('auto_generate_insight');
        });
    }
};
