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
        Schema::create('marketing_ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('question', 500)->nullable();
            $table->longText('input_payload')->nullable();
            $table->string('status', 20);
            $table->json('content')->nullable();
            $table->string('error_message', 255)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->date('from_on');
            $table->date('to_on');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_owner_user_id', 'kind', 'id']);
            $table->index(['client_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marketing_ai_requests');
    }
};
