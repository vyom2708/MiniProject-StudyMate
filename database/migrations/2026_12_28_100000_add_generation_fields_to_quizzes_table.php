<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every quiz generation creates a new quiz, so the generation status lives on
 * the quiz itself (ai_generations holds one row per material + type).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            // Set when the quiz was limited to one topic.
            $table->foreignId('topic_id')->nullable()->after('material_id')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('requested_count')->nullable()->after('question_count');
            $table->string('status', 20)->default('ready')->after('requested_count');
            $table->string('error_code', 50)->nullable()->after('status');
            $table->string('error_message', 500)->nullable()->after('error_code');
            $table->string('provider', 30)->nullable()->after('error_message');
            $table->string('model', 100)->nullable()->after('provider');
            $table->unsignedInteger('input_chars')->nullable()->after('model');
            $table->unsignedInteger('source_chars')->nullable()->after('input_chars');
            $table->boolean('is_partial')->default(false)->after('source_chars');
            $table->unsignedSmallInteger('chunk_count')->nullable()->after('is_partial');
            $table->unsignedSmallInteger('request_count')->nullable()->after('chunk_count');
            $table->timestamp('generated_at')->nullable()->after('request_count');
            $table->timestamp('started_at')->nullable()->after('generated_at');
            $table->timestamp('finished_at')->nullable()->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('topic_id');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn([
                'requested_count', 'status', 'error_code', 'error_message', 'provider', 'model', 'input_chars',
                'source_chars', 'is_partial', 'chunk_count', 'request_count', 'generated_at', 'started_at', 'finished_at',
            ]);
        });
    }
};
