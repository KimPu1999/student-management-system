<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep installations that already had Sanctum's stock token table
     * compatible with the finite-lived token contract.
     */
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens') && !Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                $table->timestamp('expires_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        // The column may have been supplied by the original Sanctum schema;
        // leaving it in place preserves data and makes rollback non-destructive.
    }
};
