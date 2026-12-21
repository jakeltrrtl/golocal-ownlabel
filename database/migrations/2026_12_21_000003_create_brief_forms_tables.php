<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brief_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('brief_form_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brief_form_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('label');
            $table->string('type'); // text, textarea, number, currency, date, select, multiselect, boolean, files, claims
            $table->text('help_text')->nullable();
            $table->json('options')->nullable();
            $table->string('media_category')->nullable(); // for "claims" fields: which media library category to offer
            $table->boolean('required')->default(false);
            $table->boolean('director_only')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['brief_form_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brief_form_fields');
        Schema::dropIfExists('brief_forms');
    }
};
