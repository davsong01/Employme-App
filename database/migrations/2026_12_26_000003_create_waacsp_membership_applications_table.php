<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('waacsp_membership_applications')) {
            return;
        }

        Schema::create('waacsp_membership_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('membership_type');
            $table->json('program_ids');
            $table->json('application_data');
            $table->string('certificate_path')->nullable();
            $table->string('sync_status')->default('pending');
            $table->text('sync_response')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'membership_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waacsp_membership_applications');
    }
};
