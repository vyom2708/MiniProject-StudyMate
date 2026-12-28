<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generation status of each AI artifact of a material (summary, flashcards,
 * topics): one row per material + type. The content itself lives in
 * summaries / flashcards / topics; this row says whether it is pending,
 * generating, ready or failed, and which provider/model produced it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->json('options')->nullable()->comment('e.g. {"count": 10} for flashcards');

            $table->string('error_code', 50)->nullable();
            $table->string('error_message', 500)->nullable();

            // Describe the content currently saved (set on success only).
            $table->string('provider', 30)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_chars')->nullable()->comment('characters sent to the AI');
            $table->unsignedInteger('source_chars')->nullable()->comment('characters in the material');
            $table->boolean('is_partial')->default(false)->comment('only the first input_chars were used');
            $table->unsignedSmallInteger('chunk_count')->nullable();
            $table->unsignedSmallInteger('request_count')->nullable()->comment('AI calls used');
            $table->timestamp('generated_at')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['material_id', 'type']);
            $table->index(['user_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
    }
};
