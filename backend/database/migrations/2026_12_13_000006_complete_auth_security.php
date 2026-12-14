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
        if (!Schema::hasColumn('users', 'password_changed_at')) {
            Schema::table('users', fn (Blueprint $table): mixed => $table->timestampTz('password_changed_at')->nullable());
        }
        if (!Schema::hasColumn('users', 'last_login_at')) {
            Schema::table('users', fn (Blueprint $table): mixed => $table->timestampTz('last_login_at')->nullable());
        }
        if (!Schema::hasColumn('users', 'locked_until')) {
            Schema::table('users', fn (Blueprint $table): mixed => $table->timestampTz('locked_until')->nullable());
        }
        if (!Schema::hasColumn('users', 'security_version')) {
            Schema::table('users', fn (Blueprint $table): mixed => $table->unsignedInteger('security_version')->default(1));
        }

        if (!Schema::hasTable('email_verification_tokens')) {
            $uuidDefault = DatabaseUuid::expression();
            Schema::create('email_verification_tokens', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->uuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token_hash', 128)->unique();
                $table->timestampTz('expires_at');
                $table->timestampTz('used_at')->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->index(['user_id', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verification_tokens');
    }
};
