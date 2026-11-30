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
        Schema::create('client_ad_delivery_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_engagement_target_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('issue_key', 80);
            $table->string('status', 50);
            $table->string('message', 400);
            $table->dateTime('first_detected_at');
            $table->dateTime('last_detected_at');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'source', 'issue_key']);
            $table->index(['client_id', 'resolved_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_ad_delivery_issues');
    }
};
