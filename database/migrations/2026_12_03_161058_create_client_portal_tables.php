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
        Schema::create('client_portal_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 255);
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('login_token_hash', 64)->nullable()->unique();
            $table->timestamp('login_token_expires_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'email']);
            $table->index('email');
        });

        Schema::create('client_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('type', 20);
            $table->string('status', 30);
            $table->unsignedInteger('current_version')->default(1);
            $table->date('due_on')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by_contact_id')->nullable()->constrained('client_portal_contacts')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });

        Schema::create('client_approval_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_approval_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('description')->nullable();
            $table->string('asset_url', 2048)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['client_approval_id', 'version']);
        });

        Schema::create('client_approval_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_approval_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('action', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_portal_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['client_approval_id', 'id']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('portal_brand_name', 80)->nullable();
        });

        Schema::table('client_tasks', function (Blueprint $table) {
            $table->boolean('client_visible')->default(false);
        });

        Schema::table('client_task_activities', function (Blueprint $table) {
            $table->foreignId('client_portal_contact_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_task_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_portal_contact_id');
        });

        Schema::table('client_tasks', function (Blueprint $table) {
            $table->dropColumn('client_visible');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('portal_brand_name');
        });

        Schema::dropIfExists('client_approval_events');
        Schema::dropIfExists('client_approval_versions');
        Schema::dropIfExists('client_approvals');
        Schema::dropIfExists('client_portal_contacts');
    }
};
