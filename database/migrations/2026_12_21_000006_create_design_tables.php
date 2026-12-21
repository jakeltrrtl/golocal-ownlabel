<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_concepts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('design_concepts')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('title');
            $table->text('summary')->nullable();
            $table->json('direction')->nullable(); // palette, typography, layout notes from the plan step
            $table->longText('label_svg')->nullable();
            $table->longText('mockup_svg')->nullable();
            $table->string('status')->default('rendering'); // rendering, ready, approved, rejected, failed
            $table->text('error')->nullable();
            $table->string('ai_model')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_concept_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('result_concept_id')->nullable()->constrained('design_concepts')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role'); // user, assistant
            $table->text('content');
            $table->string('status')->default('complete'); // pending, complete, failed
            $table->timestamps();
        });

        Schema::create('production_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_concept_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('generating'); // generating, ready, failed
            $table->longText('cutter_guide_svg')->nullable();
            $table->json('print_spec')->nullable();
            $table->text('error')->nullable();
            $table->string('ai_model')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_documents');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('design_concepts');
    }
};
