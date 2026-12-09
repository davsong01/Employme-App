<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->string('source_key')->nullable()->unique();
        });
        Schema::table('assessment_score_changes', function (Blueprint $table) {
            $table->json('context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_score_changes', fn (Blueprint $table) => $table->dropColumn('context'));
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropUnique(['source_key']);
            $table->dropColumn('source_key');
        });
    }
};
