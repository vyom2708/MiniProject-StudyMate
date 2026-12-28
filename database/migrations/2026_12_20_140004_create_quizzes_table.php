<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Nullable: adaptive revision quizzes can span several materials.
            // Deleting a material keeps its quizzes and attempt history.
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('difficulty', 10)->default('medium');
            $table->unsignedSmallInteger('question_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('material_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quizzes');
    }
};
