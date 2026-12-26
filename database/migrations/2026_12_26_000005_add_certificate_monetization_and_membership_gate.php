<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('programs', 'monetize_certificate')) {
            Schema::table('programs', fn (Blueprint $table) => $table->string('monetize_certificate')->default('no'));
        }
        if (!Schema::hasColumn('programs', 'certificate_fee')) {
            Schema::table('programs', fn (Blueprint $table) => $table->decimal('certificate_fee', 12, 2)->nullable());
        }
        if (!Schema::hasColumn('programs', 'waacsp_membership_requires_paid_certificate')) {
            Schema::table('programs', fn (Blueprint $table) => $table->string('waacsp_membership_requires_paid_certificate')->default('no'));
        }

        if (!Schema::hasTable('certificate_payment_proofs')) {
            Schema::create('certificate_payment_proofs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('program_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 12, 2);
                $table->string('file');
                $table->string('status')->default('pending');
                $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
                $table->text('admin_note')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'program_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_payment_proofs');
        $columns = array_values(array_filter(
            ['monetize_certificate', 'certificate_fee', 'waacsp_membership_requires_paid_certificate'],
            fn (string $column) => Schema::hasColumn('programs', $column)
        ));
        if ($columns !== []) {
            Schema::table('programs', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
