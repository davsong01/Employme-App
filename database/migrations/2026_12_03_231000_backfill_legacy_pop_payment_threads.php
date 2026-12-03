<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pops')
            || ! Schema::hasTable('payment_threads')
            || ! Schema::hasTable('temp_transactions')
            || ! Schema::hasColumn('pops', 'payment_thread_id')) {
            return;
        }

        $proofs = DB::table('pops')
            ->whereNull('payment_thread_id')
            ->whereNotNull('file')
            ->get();

        foreach ($proofs as $proof) {
            $candidates = DB::table('payment_threads as threads')
                ->join('temp_transactions as transactions', 'transactions.id', '=', 'threads.payment_id')
                ->whereRaw('LOWER(TRIM(transactions.email)) = ?', [strtolower(trim((string) $proof->email))])
                ->where('transactions.status', 'complete')
                ->where('transactions.is_package', (int) ($proof->is_package ?? 0))
                ->where('transactions.program_id', (int) ($proof->is_package ? $proof->group_id : $proof->program_id))
                ->where('threads.amount', $proof->amount)
                ->select('threads.id as thread_id', 'threads.payment_id', 'threads.created_at')
                ->get();

            if ($candidates->isEmpty()) {
                continue;
            }

            $proofDate = Carbon::parse($proof->date ?? $proof->created_at);
            $ranked = $candidates
                ->map(fn ($candidate) => [
                    'candidate' => $candidate,
                    'distance' => abs($proofDate->diffInSeconds(Carbon::parse($candidate->created_at), false)),
                ])
                ->sortBy('distance')
                ->values();

            // Leave ties unlinked instead of assigning a proof to the wrong payment.
            if ($ranked->count() > 1 && $ranked[0]['distance'] === $ranked[1]['distance']) {
                continue;
            }

            $match = $ranked[0]['candidate'];
            DB::table('pops')
                ->where('id', $proof->id)
                ->whereNull('payment_thread_id')
                ->update([
                    'temp_transaction_id' => $proof->temp_transaction_id ?: $match->payment_id,
                    'payment_thread_id' => $match->thread_id,
                ]);
        }
    }

    public function down(): void
    {
        // Keep the repaired proof-to-payment links on rollback.
    }
};
