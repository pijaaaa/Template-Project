<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['can_view', 'can_create', 'can_update', 'can_delete'];

    public function up(): void
    {
        Schema::create('role_menu_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            foreach (self::COLUMNS as $column) {
                $table->boolean($column)->default(false);
            }
            $table->timestamps();
            $table->unique(['role_id', 'menu_id']);
        });

        // null = mengikuti role.
        Schema::create('user_menu_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            foreach (self::COLUMNS as $column) {
                $table->boolean($column)->nullable();
            }
            $table->timestamps();
            $table->unique(['user_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_menu_permissions');
        Schema::dropIfExists('role_menu_permissions');
    }
};
