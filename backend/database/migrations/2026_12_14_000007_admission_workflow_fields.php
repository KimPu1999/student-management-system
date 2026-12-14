<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admission_applications') && !Schema::hasColumn('admission_applications', 'applicant_name')) {
            Schema::table('admission_applications', function (Blueprint $table): void {
                $table->string('applicant_name', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        // The field is additive and intentionally preserved during rollback.
    }
};
