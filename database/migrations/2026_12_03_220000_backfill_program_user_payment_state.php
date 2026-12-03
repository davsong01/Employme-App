<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfillLinkedPayments(false);
        $this->backfillLinkedPayments(true);
    }

    public function down(): void
    {
        // This data migration is intentionally irreversible. A rollback must
        // not replace newer canonical payment values with older log values.
    }

    private function backfillLinkedPayments(bool $matchByInvoice): void
    {
        $query = DB::table('program_user as pu')
            ->join('temp_transactions as tt', function ($join) use ($matchByInvoice) {
                if ($matchByInvoice) {
                    $join->on('pu.invoice_id', '=', 'tt.invoice_id');
                } else {
                    $join->on('pu.transid', '=', 'tt.transid');
                }
            })
            ->where('tt.status', 'complete')
            ->where(function ($query) {
                $query->whereColumn('tt.user_id', 'pu.user_id')
                    ->orWhereNull('tt.user_id');
            });

        if ($matchByInvoice) {
            $query->whereNull('pu.transid')->whereNotNull('pu.invoice_id');
        }

        // Preserve canonical values that were already maintained on the
        // participant-program row. Backfill only rows left at pivot defaults.
        $query->where(function ($query) {
            $query->whereNull('pu.amount')->orWhere('pu.amount', '<=', 0);
        })->where(function ($query) {
            $query->whereNull('pu.balance')->orWhere('pu.balance', '<=', 0);
        });

        $query->update([
            'pu.transid' => DB::raw('tt.transid'),
            'pu.amount' => DB::raw('COALESCE(tt.amount, pu.amount, 0)'),
            'pu.balance' => DB::raw('COALESCE(tt.balance, pu.balance, 0)'),
            'pu.paymentStatus' => DB::raw('CASE WHEN COALESCE(tt.balance, 0) <= 0 THEN 1 ELSE 0 END'),
            'pu.paymenttype' => DB::raw("CASE LOWER(COALESCE(tt.payment_type, tt.type, 'full')) WHEN 'part' THEN 'Part' WHEN 'earlybird' THEN 'Earlybird' ELSE 'Full' END"),
            'pu.t_type' => DB::raw('COALESCE(tt.t_type, pu.t_type)'),
            'pu.t_location' => DB::raw('COALESCE(tt.location, pu.t_location)'),
            'pu.training_mode' => DB::raw('COALESCE(tt.training_mode, pu.training_mode)'),
            'pu.facilitator_id' => DB::raw('COALESCE(tt.facilitator_id, pu.facilitator_id)'),
            'pu.currency' => DB::raw('COALESCE(tt.currency, pu.currency)'),
            'pu.currency_symbol' => DB::raw('COALESCE(tt.currency_symbol, pu.currency_symbol)'),
            'pu.payment_mode' => DB::raw('COALESCE(tt.payment_mode, pu.payment_mode)'),
            'pu.preferred_timing' => DB::raw('COALESCE(tt.preferred_timing, pu.preferred_timing)'),
            'pu.coupon_id' => DB::raw('COALESCE(tt.coupon_id, pu.coupon_id)'),
            'pu.coupon_amount' => DB::raw('COALESCE(tt.coupon_amount, tt.discount, pu.coupon_amount)'),
            'pu.coupon_code' => DB::raw('COALESCE(tt.coupon_code, pu.coupon_code)'),
            'pu.updated_at' => DB::raw('CURRENT_TIMESTAMP'),
        ]);
    }
};
