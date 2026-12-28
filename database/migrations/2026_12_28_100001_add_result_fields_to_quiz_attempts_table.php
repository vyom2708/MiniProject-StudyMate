<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            // score / total * 100, computed by the server on submit.
            $table->decimal('percentage', 5, 2)->default(0)->after('total');
            // Reported by the client; informational only, never used for scoring.
            $table->unsignedInteger('time_spent_seconds')->nullable()->after('percentage');
        });

        Schema::table('topic_performance', function (Blueprint $table) {
            // Levels are set by the adaptive engine (Milestone 5). Until then
            // a topic has counters only, not a made-up "weak" level.
            $table->string('level', 20)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('topic_performance')->whereNull('level')->update(['level' => 'weak']);

        Schema::table('topic_performance', function (Blueprint $table) {
            $table->string('level', 20)->default('weak')->nullable(false)->change();
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn(['percentage', 'time_spent_seconds']);
        });
    }
};
