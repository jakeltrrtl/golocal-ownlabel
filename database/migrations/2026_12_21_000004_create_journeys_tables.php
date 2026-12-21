<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journeys', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('journey_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journey_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('kind')->default('standard'); // standard, ai_design, production, complete
            $table->string('responsible_role')->default('director'); // who must act at this stage
            $table->boolean('requires_approval')->default(true); // only directors can move it on
            $table->unsignedInteger('target_days')->nullable(); // flag as overdue after N days
            $table->string('color')->default('slate');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_stages');
        Schema::dropIfExists('journeys');
    }
};
