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
        Schema::create('monitor_visual_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->decimal('threshold_percent', 5, 2)->default(10);
            $table->string('required_selector', 255)->nullable();
            $table->unsignedBigInteger('baseline_snapshot_id')->nullable();
            $table->timestamps();
        });

        Schema::create('monitor_visual_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('path', 255)->nullable();
            $table->string('diff_path', 255)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->decimal('difference_percent', 5, 2)->nullable();
            $table->boolean('selector_found')->nullable();
            $table->unsignedSmallInteger('form_count')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['monitor_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitor_visual_snapshots');
        Schema::dropIfExists('monitor_visual_settings');
    }
};
