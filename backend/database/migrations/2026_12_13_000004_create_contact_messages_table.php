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
        if (!Schema::hasTable('contact_messages')) {
            $uuidDefault = DatabaseUuid::expression();
            Schema::create('contact_messages', function (Blueprint $table) use ($uuidDefault): void {
                $table->uuid('id')->default(DB::raw($uuidDefault))->primary();
                $table->string('name', 160);
                $table->string('email', 190)->index();
                $table->string('subject', 200);
                $table->text('message');
                $table->string('status', 30)->default('new')->index();
                $table->timestampsTz();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
