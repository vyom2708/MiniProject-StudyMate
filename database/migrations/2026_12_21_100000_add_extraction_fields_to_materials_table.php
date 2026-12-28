<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 2: what kind of material it is, the original file name (for
 * downloads), and the results of text extraction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            // pdf | txt | paste (App\Enums\MaterialSource)
            $table->string('source', 10)->default('pdf')->after('subject');
            $table->string('original_name')->nullable()->after('file_path')
                ->comment('Client file name, used only as the download name');
            $table->unsignedInteger('page_count')->nullable()->after('extracted_text');
            $table->unsignedInteger('word_count')->nullable()->after('page_count');
            $table->unsignedInteger('char_count')->nullable()->after('word_count');
            $table->boolean('is_truncated')->default(false)->after('char_count');

            $table->index(['user_id', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'subject']);
            $table->dropColumn(['source', 'original_name', 'page_count', 'word_count', 'char_count', 'is_truncated']);
        });
    }
};
