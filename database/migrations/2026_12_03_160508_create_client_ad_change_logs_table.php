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
        Schema::create('client_ad_campaign_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('subject_key', 60);
            $table->string('subject_name', 255)->default('');
            $table->string('status', 40)->default('');
            $table->decimal('budget_amount', 18, 4)->nullable();
            $table->string('budget_type', 20)->nullable();
            $table->timestamp('observed_at');
            $table->timestamps();

            $table->unique(['client_id', 'source', 'subject_key'], 'client_ad_campaign_states_subject_unique');
        });

        Schema::create('client_ad_change_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_engagement_target_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('subject_key', 60);
            $table->string('subject_name', 255)->default('');
            $table->string('change_type', 20);
            $table->string('from_value', 120)->nullable();
            $table->string('to_value', 120)->nullable();
            $table->decimal('change_percent', 9, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('noted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('detected_at');
            $table->timestamps();

            $table->index(['client_id', 'detected_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_ad_change_logs');
        Schema::dropIfExists('client_ad_campaign_states');
    }
};
