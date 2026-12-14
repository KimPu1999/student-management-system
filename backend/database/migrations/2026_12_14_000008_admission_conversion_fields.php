<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('students') && !Schema::hasColumn('students', 'source_application_id')) {
            Schema::table('students', function (Blueprint $table): void {
                $table->uuid('source_application_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        // The field is additive and intentionally preserved during rollback.
    }
};
