<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\DatabaseUuid;

return new class extends Migration
{
    public function up(): void
    {
        $uuidDefault = DatabaseUuid::expression();
        if (!Schema::hasTable('tenants')) {
            Schema::create('tenants', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->string('name', 160);
                $table->string('slug', 100)->unique();
                $table->string('status', 30)->default('active');
                $table->string('timezone', 80)->default('Asia/Yangon');
                $table->char('currency', 3)->default('MMK');
                $table->timestampsTz();
            });
        }
        if (!Schema::hasTable('tenant_memberships')) {
            Schema::create('tenant_memberships', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 30)->default('active');
                $table->timestampsTz();
                $table->unique(['tenant_id', 'user_id']);
            });
        }
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('name', 160);
                $table->string('code', 50);
                $table->string('status', 30)->default('active');
                $table->timestampsTz();
                $table->unique(['tenant_id', 'code']);
                $table->unique(['id', 'tenant_id']);
            });
        }
        if (!Schema::hasTable('students')) {
            Schema::create('students', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
                $table->string('student_identifier', 40);
                $table->string('status', 30)->default('active');
                $table->string('full_name', 200);
                $table->string('myanmar_name', 200)->nullable();
                $table->string('preferred_name', 160)->nullable();
                $table->date('date_of_birth')->nullable();
                $table->date('admission_date')->nullable();
                $table->timestampsTz();
                $table->unique(['tenant_id', 'student_identifier']);
                $table->index(['tenant_id', 'branch_id', 'status']);
                $table->index(['tenant_id', 'full_name']);
            });
        }
        if (!Schema::hasTable('student_status_histories')) {
            Schema::create('student_status_histories', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
                $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30);
                $table->text('reason')->nullable();
                $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampTz('created_at')->useCurrent();
                $table->index(['tenant_id', 'student_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_status_histories');
        Schema::dropIfExists('students');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('tenant_memberships');
        Schema::dropIfExists('tenants');
    }
};
