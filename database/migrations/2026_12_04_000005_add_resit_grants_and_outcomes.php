<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_resit_grants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('delivery', 16)->default('online');
            $table->unsignedBigInteger('authorized_by');
            $table->string('authorizer_name');
            $table->string('authorizer_role');
            $table->string('authorizer_model');
            $table->text('reason');
            $table->dateTime('expires_at')->nullable()->index();
            $table->unsignedBigInteger('attempt_id')->nullable();
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->string('revoker_name')->nullable();
            $table->string('revoker_role')->nullable();
            $table->string('revoker_model')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('assessment_resit_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('resit_grant_id')->unique();
            $table->string('recipient')->nullable();
            $table->json('payload');
            $table->unsignedInteger('delivery_attempts')->default(0);
            $table->dateTime('available_at')->nullable()->index();
            $table->dateTime('reserved_until')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });
        Schema::create('assessment_outcomes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('user_id');
            $table->string('policy', 16)->default('latest');
            $table->unsignedBigInteger('selected_attempt_id')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['assessment_id', 'user_id']);
        });
        Schema::create('assessment_outcome_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_outcome_id')->index();
            $table->unsignedInteger('revision');
            $table->string('previous_policy', 16);
            $table->string('new_policy', 16);
            $table->unsignedBigInteger('previous_attempt_id')->nullable();
            $table->unsignedBigInteger('new_attempt_id')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('actor_name');
            $table->string('actor_role');
            $table->string('actor_model');
            $table->text('reason');
            $table->json('context')->nullable();
            $table->dateTime('changed_at');
            $table->unique(['assessment_outcome_id', 'revision']);
        });
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->unsignedBigInteger('resit_grant_id')->nullable()->index();
            $table->string('legacy_result_table', 16)->nullable();
            $table->unsignedBigInteger('legacy_result_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_attempts', fn (Blueprint $table) => $table->dropColumn(['resit_grant_id', 'legacy_result_table', 'legacy_result_id']));
        Schema::dropIfExists('assessment_outcome_changes');
        Schema::dropIfExists('assessment_outcomes');
        Schema::dropIfExists('assessment_resit_notifications');
        Schema::dropIfExists('assessment_resit_grants');
    }
};
