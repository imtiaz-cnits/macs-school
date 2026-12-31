<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $table): void {
            if (!Schema::hasColumn('fee_payments', 'invoice_gross_snapshot')) {
                $table->decimal('invoice_gross_snapshot', 10, 2)->nullable()->after('fine_amount');
            }

            if (!Schema::hasColumn('fee_payments', 'invoice_discount_snapshot')) {
                $table->decimal('invoice_discount_snapshot', 10, 2)->nullable()->after('invoice_gross_snapshot');
            }

            if (!Schema::hasColumn('fee_payments', 'invoice_fine_snapshot')) {
                $table->decimal('invoice_fine_snapshot', 10, 2)->nullable()->after('invoice_discount_snapshot');
            }

            if (!Schema::hasColumn('fee_payments', 'invoice_net_snapshot')) {
                $table->decimal('invoice_net_snapshot', 10, 2)->nullable()->after('invoice_fine_snapshot');
            }

            if (!Schema::hasColumn('fee_payments', 'prev_paid_snapshot')) {
                $table->decimal('prev_paid_snapshot', 10, 2)->nullable()->after('invoice_net_snapshot');
            }

            if (!Schema::hasColumn('fee_payments', 'remaining_due_snapshot')) {
                $table->decimal('remaining_due_snapshot', 10, 2)->nullable()->after('prev_paid_snapshot');
            }
        });
    }

    public function down(): void
    {
        $columns = [
            'invoice_gross_snapshot',
            'invoice_discount_snapshot',
            'invoice_fine_snapshot',
            'invoice_net_snapshot',
            'prev_paid_snapshot',
            'remaining_due_snapshot',
        ];

        $existing = array_values(array_filter(
            $columns,
            static fn (string $col): bool => Schema::hasColumn('fee_payments', $col)
        ));

        if (!empty($existing)) {
            Schema::table('fee_payments', function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
