<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            // Tanpa foreign key: riwayat bertahan setelah user dihapus.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email');
            $table->string('event', 10);
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });

        Schema::create('login_throttles', function (Blueprint $table) {
            // Hash dari email atau IP.
            $table->char('key', 64)->primary();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_throttles');
        Schema::dropIfExists('login_histories');
    }
};
