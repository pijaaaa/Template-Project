<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('golive_checks', function (Blueprint $table) {
            $table->id();
            $table->string('target', 10);
            $table->string('item', 30);
            $table->string('note', 500)->nullable();
            // Tanpa foreign key: catatan bertahan setelah user dihapus.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
            $table->unique(['target', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('golive_checks');
    }
};
