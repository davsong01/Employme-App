<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->string('active_key')->nullable()->unique();
            $table->dateTime('deadline_at')->nullable()->index();
            $table->dateTime('last_saved_at')->nullable();
            $table->unsignedInteger('answer_revision')->default(0);
            $table->string('submission_method', 16)->nullable();
        });
        Schema::create('assessment_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_attempt_id');
            $table->string('event', 16);
            $table->string('recipient')->nullable();
            $table->json('payload');
            $table->unsignedInteger('delivery_attempts')->default(0);
            $table->dateTime('available_at')->nullable()->index();
            $table->dateTime('reserved_until')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['assessment_attempt_id', 'event'], 'assessment_notification_event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_notifications');
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropUnique(['active_key']);
            $table->dropColumn(['active_key', 'deadline_at', 'last_saved_at', 'answer_revision', 'submission_method']);
        });
    }
};
