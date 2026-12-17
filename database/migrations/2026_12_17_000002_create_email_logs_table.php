<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->nullable()->index();
            $table->string('provider_id')->nullable()->index();
            $table->string('priority')->default('normal');
            $table->text('recipient')->nullable();
            $table->text('delivery_recipient')->nullable();
            $table->string('type')->nullable()->index();
            $table->text('subject')->nullable();
            $table->longText('content')->nullable();
            $table->json('attachments')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('sent_at')->nullable()->index();
            $table->json('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
