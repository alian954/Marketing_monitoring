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
        Schema::create('client_ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('account_id', 32);
            $table->string('campaign_id', 32);
            $table->string('campaign_name', 255);
            $table->char('currency_code', 3);
            $table->decimal('spend_amount', 18, 4);
            $table->date('spend_from_on');
            $table->date('spend_to_on');
            $table->timestamp('ignored_at')->nullable();
            $table->foreignId('ignored_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['client_id', 'source', 'campaign_id']);
        });

        Schema::create('client_ad_campaign_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->timestamp('last_succeeded_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'source']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_ad_campaign_scans');
        Schema::dropIfExists('client_ad_campaigns');
    }
};
