<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('series_tag', function (Blueprint $table) {
            $table->unsignedSmallInteger('auto_position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('series_tag', function (Blueprint $table) {
            $table->dropColumn('auto_position');
        });
    }
};
