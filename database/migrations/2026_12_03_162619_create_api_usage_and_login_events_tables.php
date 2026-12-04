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
        Schema::create('api_token_daily_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_token_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('workspace_owner_user_id');
            $table->date('used_on');
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->timestamps();

            $table->unique(['api_token_id', 'used_on']);
            $table->index(['workspace_owner_user_id', 'used_on']);
        });

        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email_hash', 64)->nullable();
            $table->string('guard', 20);
            $table->boolean('succeeded');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'id']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('api_token_daily_usages');
    }
};
