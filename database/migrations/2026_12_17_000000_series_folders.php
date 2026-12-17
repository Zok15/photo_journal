<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
        Schema::create('folder_series', function (Blueprint $table) {
            $table->foreignId('folder_id')->constrained()->cascadeOnDelete();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();
            $table->primary(['folder_id', 'series_id']);
            $table->index(['series_id', 'folder_id']);
        });
        Schema::create('import_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->char('digest', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('series_imports', function (Blueprint $table) {
            $table->foreignId('import_key_id')->constrained()->cascadeOnDelete();
            $table->foreignId('series_id')->primary()->constrained('series')->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->unique(['import_key_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series_imports');
        Schema::dropIfExists('import_keys');
        Schema::dropIfExists('folder_series');
        Schema::dropIfExists('folders');
    }
};
