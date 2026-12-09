<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('module_id')->nullable()->index();
            $table->string('title');
            $table->string('category', 32);
            $table->string('phase', 16);
            $table->string('delivery', 16);
            $table->decimal('max_score', 10, 2);
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('attempt_number');
            $table->string('status', 24);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->date('completed_on')->nullable();
            $table->json('assessment_snapshot');
            $table->json('answers')->nullable();
            $table->decimal('score', 10, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->unsignedInteger('grade_revision')->default(0);
            $table->timestamps();
            $table->unique(['assessment_id', 'user_id', 'attempt_number'], 'assessment_attempt_number');
        });
        Schema::create('assessment_score_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_attempt_id')->index();
            $table->unsignedInteger('revision');
            $table->decimal('previous_score', 10, 2)->nullable();
            $table->decimal('new_score', 10, 2);
            $table->text('previous_feedback')->nullable();
            $table->text('new_feedback')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('actor_name');
            $table->string('actor_role');
            $table->text('reason');
            $table->dateTime('changed_at');
            $table->unique(['assessment_attempt_id', 'revision'], 'assessment_grade_revision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_score_changes');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessments');
    }
};
