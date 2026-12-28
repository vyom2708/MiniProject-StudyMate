<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revision_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->string('status', 20)->default('pending');
            // Human-readable explanation from the rule-based engine,
            // e.g. "Accuracy dropped to 40% in your last 10 answers".
            $table->string('reason', 500);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_date']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revision_tasks');
    }
};
