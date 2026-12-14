<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_invitations')) {
            if (!Schema::hasColumn('user_invitations', 'name')) {
                Schema::table('user_invitations', fn (Blueprint $table) => $table->string('name', 160)->nullable());
            }
            return;
        }

        Schema::create('user_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('branch_id')->nullable();
            $table->uuid('role_id');
            $table->string('email', 190);
            $table->string('name', 160)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 30)->default('pending')->index();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->uuid('created_by');
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'email', 'status']);
        });
    }

    public function down(): void
    {
        // This table may have been created by the pre-existing Phase 02 SQL
        // contract; never remove it during an additive migration rollback.
    }
};
