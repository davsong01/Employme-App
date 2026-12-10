<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('results', 'redo_test')) {
            Schema::table('results', function (Blueprint $table) {
                $table->dropColumn('redo_test');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('results') && ! Schema::hasColumn('results', 'redo_test')) {
            Schema::table('results', function (Blueprint $table) {
                $table->integer('redo_test')->default(0);
            });
        }
    }
};
