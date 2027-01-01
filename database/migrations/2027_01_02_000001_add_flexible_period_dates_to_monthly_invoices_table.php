<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RANGE_INDEX = 'monthly_invoices_customer_period_range_idx';

    public function up(): void
    {
        Schema::table('monthly_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('monthly_invoices', 'period_start')) {
                $table->date('period_start')->nullable()->after('billing_period');
            }

            if (! Schema::hasColumn('monthly_invoices', 'period_end')) {
                $table->date('period_end')->nullable()->after('period_start');
            }

            if (! Schema::hasIndex('monthly_invoices', self::RANGE_INDEX)) {
                $table->index(['customer_id', 'period_start', 'period_end'], self::RANGE_INDEX);
            }
        });

        $invoices = DB::table('monthly_invoices')
            ->select(['id', 'billing_period', 'period_start', 'period_end'])
            ->where(static function (Builder $query): void {
                $query->whereNull('period_start')->orWhereNull('period_end');
            })
            ->lazyById(100);

        foreach ($invoices as $invoice) {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])\z/', (string) $invoice->billing_period)) {
                continue;
            }

            $month = Carbon::createFromFormat('!Y-m', $invoice->billing_period);
            DB::table('monthly_invoices')->where('id', $invoice->id)->update([
                'period_start' => $invoice->period_start ?? $month->copy()->startOfMonth()->toDateString(),
                'period_end' => $invoice->period_end ?? $month->copy()->endOfMonth()->toDateString(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('monthly_invoices', function (Blueprint $table): void {
            if (Schema::hasIndex('monthly_invoices', self::RANGE_INDEX)) {
                $table->dropIndex(self::RANGE_INDEX);
            }

            foreach (['period_start', 'period_end'] as $column) {
                if (Schema::hasColumn('monthly_invoices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
