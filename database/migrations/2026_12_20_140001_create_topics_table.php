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
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // A topic outlives the material it was first found in, so its
            // performance history survives deleting that material.
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 100);
            $table->string('name', 150);
            $table->timestamps();

            // One topic per name per subject per student: AI output is merged into it.
            $table->unique(['user_id', 'subject', 'name']);
            $table->index('material_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topics');
    }
};
