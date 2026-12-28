<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students report wrong or unhelpful AI output (a summary, one flashcard, a topic).
 * Reviewed by admins in a later milestone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Kept after the material is deleted so admins can still see the report.
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('artifact_type', 20);
            $table->unsignedBigInteger('artifact_id');
            $table->text('reason');
            $table->string('status', 20)->default('open');
            $table->timestamps();

            $table->index(['artifact_type', 'artifact_id']);
            $table->index(['status', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reports');
    }
};
