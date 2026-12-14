<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contact_messages') && !Schema::hasColumn('contact_messages', 'tenant_id')) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->uuid('tenant_id')->nullable()->index();
                $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Contact records and their new scope are intentionally preserved during rollback.
    }
};
