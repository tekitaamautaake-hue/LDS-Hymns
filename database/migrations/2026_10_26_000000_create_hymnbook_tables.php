<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('hymns', function (Blueprint $table) {
            $table->id();
            // Unique among non-deleted hymns; enforced in validation because
            // deleted hymns are kept (soft deletes) so phones can remove them.
            $table->unsignedInteger('number')->index();
            $table->string('title');
            $table->string('english_title')->nullable();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('audio_url', 2048)->nullable();
            $table->string('status', 16)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('updated_at');
        });

        Schema::create('verses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hymn_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 16)->default('verse'); // verse | chorus
            $table->text('text');
            $table->timestamps();
        });

        Schema::create('sheet_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hymn_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('page');
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('hymn_number')->nullable();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('sheet_pages');
        Schema::dropIfExists('verses');
        Schema::dropIfExists('hymns');
        Schema::dropIfExists('topics');
    }
};
