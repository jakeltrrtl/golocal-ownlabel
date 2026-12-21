<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // When the current concept run started, and how far the planning step has got (0-100).
            $table->timestamp('ai_started_at')->nullable()->after('ai_error');
            $table->unsignedTinyInteger('ai_progress')->nullable()->after('ai_started_at');
        });

        Schema::table('design_concepts', function (Blueprint $table) {
            // How far the AI has got drawing this concept (0-100).
            $table->unsignedTinyInteger('progress')->default(0)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('design_concepts', fn (Blueprint $table) => $table->dropColumn('progress'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['ai_started_at', 'ai_progress']));
    }
};
