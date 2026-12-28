<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->text('text');
            $table->json('options')->comment('Array of answer strings');
            $table->unsignedTinyInteger('correct_index')->comment('0-based index into options');
            $table->text('explanation')->nullable();
            $table->string('difficulty', 10)->default('medium');
            $table->timestamps();

            $table->index(['quiz_id', 'position']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
