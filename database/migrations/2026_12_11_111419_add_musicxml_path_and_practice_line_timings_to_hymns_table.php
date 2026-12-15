<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('hymns', function (Blueprint $table) {
            $table->string('musicxml_path')->nullable();
            $table->json('practice_line_timings')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hymns', function (Blueprint $table) {
            $table->dropColumn(['musicxml_path', 'practice_line_timings']);
        });
    }
};
