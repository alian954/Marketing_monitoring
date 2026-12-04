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
        Schema::create('client_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('status', 20);
            $table->string('priority', 10);
            $table->date('due_on')->nullable();
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 30)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_reference', 40)->default('');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
            $table->index(['assignee_user_id', 'status']);
            $table->index(['status', 'due_on']);
            $table->unique(['client_id', 'source_type', 'source_id', 'source_reference'], 'client_tasks_source_unique');
        });

        Schema::create('client_task_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('from_value', 160)->nullable();
            $table->string('to_value', 160)->nullable();
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['client_task_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_task_activities');
        Schema::dropIfExists('client_tasks');
    }
};
