<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Align legacy 100%-discounted/waived invoices (`net_amount = 0, due_amount = 0,
     * paid_amount = 0, discount >= amount, amount > 0`) from `'Unpaid'` to `'Paid'`
     * without altering any amounts, discounts, or payments.
     *
     * Note: `fee_invoices.status` ENUM is `('Unpaid','Partial','Paid','Cancelled')`.
     * Existing reports, portal APIs, and `students/view.blade.php` already treat
     * `status = 'Paid'` with `net_amount = 0, paid_amount = 0` as settled/waived.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fee_invoices')) {
            return;
        }

        DB::table('fee_invoices')
            ->where('status', 'Unpaid')
            ->where('net_amount', 0)
            ->where('due_amount', 0)
            ->where('paid_amount', 0)
            ->where('amount', '>', 0)
            ->whereColumn('discount', '>=', 'amount')
            ->update(['status' => 'Paid']);
    }

    /**
     * Reverse only qualifying 100%-waived zero-net invoices with no active payments.
     */
    public function down(): void
    {
        if (!Schema::hasTable('fee_invoices')) {
            return;
        }

        $query = DB::table('fee_invoices')
            ->where('status', 'Paid')
            ->where('net_amount', 0)
            ->where('due_amount', 0)
            ->where('paid_amount', 0)
            ->where('amount', '>', 0)
            ->whereColumn('discount', '>=', 'amount');

        if (Schema::hasTable('fee_payments')) {
            $query->whereNotExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('fee_payments')
                    ->whereColumn('fee_payments.fee_invoice_id', 'fee_invoices.id')
                    ->where('fee_payments.status', 'Active');
            });
        }

        $query->update(['status' => 'Unpaid']);
    }
};
