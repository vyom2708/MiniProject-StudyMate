<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Topics are unique per student + subject + name, so one topic ("Photosynthesis")
 * can come up in several materials. This pivot links a material to the topics
 * extracted from it; topics.material_id stays "the material it was first found in".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_topic', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['material_id', 'topic_id']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_topic');
    }
};
