<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->json('key_terms')->nullable()->after('key_points');
            $table->string('provider', 30)->nullable()->after('key_terms');
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('provider', 30)->nullable()->after('feature');
            $table->string('error_code', 50)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->dropColumn(['key_terms', 'provider']);
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropColumn(['provider', 'error_code']);
        });
    }
};
