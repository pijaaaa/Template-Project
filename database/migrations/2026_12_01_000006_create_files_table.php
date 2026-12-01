<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            // name, path, mime terenkripsi: tidak bisa dicari lewat query.
            $table->text('name');
            $table->text('path');
            $table->text('mime');
            $table->unsignedBigInteger('size');
            $table->string('module', 60)->index();
            $table->boolean('is_public')->default(false);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
