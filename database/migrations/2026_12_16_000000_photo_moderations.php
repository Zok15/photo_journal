<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->unsignedBigInteger('photos_revision')->default(0);
        });
        Schema::create('photo_moderations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('content_hash', 64)->index();
            $table->string('model', 64);
            $table->string('model_version', 64);
            $table->string('vision_version');
            $table->json('scores');
            $table->json('visual_tags');
            $table->char('policy_version', 64);
            $table->string('status', 16);
            $table->json('reasons');
            $table->string('manual_status', 16)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_moderations');
        Schema::table('series', fn (Blueprint $table) => $table->dropColumn('photos_revision'));
    }
};
