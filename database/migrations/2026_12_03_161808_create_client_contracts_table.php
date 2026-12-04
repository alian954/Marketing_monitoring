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
        Schema::create('client_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('auto_renews')->default(false);
            $table->char('currency_code', 3)->default('TWD');
            $table->decimal('monthly_fee', 14, 2)->nullable();
            $table->decimal('ad_management_fee_percent', 5, 2)->nullable();
            $table->decimal('monthly_service_hours', 6, 1)->nullable();
            $table->unsignedTinyInteger('monthly_report_count')->nullable();
            $table->text('service_scope')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('renewal_notice_days')->default(30);
            $table->timestamp('renewal_reminded_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'ends_on']);
        });

        Schema::table('client_tasks', function (Blueprint $table) {
            $table->unsignedInteger('time_spent_minutes')->default(0);
            $table->date('due_reminded_on')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_tasks', function (Blueprint $table) {
            $table->dropColumn(['time_spent_minutes', 'due_reminded_on']);
        });

        Schema::dropIfExists('client_contracts');
    }
};
