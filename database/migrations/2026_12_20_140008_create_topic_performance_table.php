<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_performance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempted')->default(0);
            $table->unsignedInteger('correct')->default(0);
            // Percentages, 0.00 - 100.00.
            $table->decimal('recent_accuracy', 5, 2)->default(0);
            $table->decimal('overall_accuracy', 5, 2)->default(0);
            $table->string('level', 20)->default('weak');
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'topic_id']);
            $table->index(['user_id', 'level']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_performance');
    }
};
