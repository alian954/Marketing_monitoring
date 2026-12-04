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
        Schema::create('monitor_web_vitals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->string('strategy', 10);
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedInteger('lcp_ms')->nullable();
            $table->decimal('cls', 6, 3)->nullable();
            $table->unsignedInteger('tbt_ms')->nullable();
            $table->unsignedInteger('fcp_ms')->nullable();
            $table->unsignedInteger('field_lcp_ms')->nullable();
            $table->decimal('field_cls', 6, 3)->nullable();
            $table->unsignedInteger('field_inp_ms')->nullable();
            $table->string('field_category', 20)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('measured_at');
            $table->timestamps();

            $table->index(['monitor_id', 'strategy', 'measured_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitor_web_vitals');
    }
};
