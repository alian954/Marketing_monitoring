<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('marketing_alert_events', function (Blueprint $table) {
            $table->string('subject_key', 120)->nullable()->after('social_engagement_target_id');
        });

        DB::table('marketing_alert_events')
            ->select('social_engagement_target_id')
            ->distinct()
            ->pluck('social_engagement_target_id')
            ->each(static function (int|string $targetId): void {
                DB::table('marketing_alert_events')
                    ->where('social_engagement_target_id', $targetId)
                    ->update(['subject_key' => 'target:'.$targetId]);
            });

        Schema::table('marketing_alert_events', function (Blueprint $table) {
            $table->unique(['marketing_alert_rule_id', 'subject_key', 'source', 'observed_on'], 'marketing_alert_events_subject_unique');
            $table->dropUnique('marketing_alert_events_dedupe_unique');
        });

        Schema::table('marketing_alert_events', function (Blueprint $table) {
            $table->unsignedBigInteger('social_engagement_target_id')->nullable()->change();
            $table->string('subject_key', 120)->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations. Client-level alerts cannot exist in the old schema and are removed.
     */
    public function down(): void
    {
        DB::table('marketing_alert_events')->whereNull('social_engagement_target_id')->delete();

        Schema::table('marketing_alert_events', function (Blueprint $table) {
            $table->unsignedBigInteger('social_engagement_target_id')->nullable(false)->change();
        });

        Schema::table('marketing_alert_events', function (Blueprint $table) {
            $table->unique(['marketing_alert_rule_id', 'social_engagement_target_id', 'source', 'observed_on'], 'marketing_alert_events_dedupe_unique');
            $table->dropUnique('marketing_alert_events_subject_unique');
            $table->dropColumn('subject_key');
        });
    }
};
