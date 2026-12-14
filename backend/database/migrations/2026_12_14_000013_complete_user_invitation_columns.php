<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_invitations') && !Schema::hasColumn('user_invitations', 'name')) {
            Schema::table('user_invitations', fn (Blueprint $table) => $table->string('name', 160)->nullable());
        }
        if (Schema::hasTable('user_invitations') && !Schema::hasColumn('user_invitations', 'updated_at')) {
            Schema::table('user_invitations', fn (Blueprint $table) => $table->timestampTz('updated_at')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve the pre-existing Phase 02 contract on rollback.
    }
};
