<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Support\DatabaseUuid;

return new class extends Migration
{
    public function up(): void
    {
        $uuidDefault = DatabaseUuid::expression();
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->string('name', 160);
                $table->string('email', 190)->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->string('status', 30)->default('pending_email_verification')->index();
                $table->rememberToken();
                $table->timestampsTz();
            });
        } else {
            Schema::table('users', function (Blueprint $table): void {
                if (!Schema::hasColumn('users', 'email_verified_at')) $table->timestamp('email_verified_at')->nullable();
                if (!Schema::hasColumn('users', 'status')) $table->string('status', 30)->default('pending_email_verification')->index();
                if (!Schema::hasColumn('users', 'remember_token')) $table->rememberToken();
            });
        }

        if (!Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table): void {
                $table->id();
                $table->uuidMorphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('password_reset_tokens');
    }
};
