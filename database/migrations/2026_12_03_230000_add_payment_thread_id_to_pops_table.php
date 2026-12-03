<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pops') && ! Schema::hasColumn('pops', 'payment_thread_id')) {
            Schema::table('pops', function (Blueprint $table) {
                $table->unsignedBigInteger('payment_thread_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pops') && Schema::hasColumn('pops', 'payment_thread_id')) {
            Schema::table('pops', function (Blueprint $table) {
                $table->dropIndex(['payment_thread_id']);
                $table->dropColumn('payment_thread_id');
            });
        }
    }
};
