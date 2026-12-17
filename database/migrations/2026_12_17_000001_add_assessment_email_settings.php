<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['settings', 'programs'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->json('assessment_email_settings')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['settings', 'programs'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('assessment_email_settings'));
        }
    }
};
