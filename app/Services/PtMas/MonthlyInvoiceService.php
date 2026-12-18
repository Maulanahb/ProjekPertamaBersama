<?php

namespace App\Services\PtMas;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MonthlyInvoiceService
{
    /**
     * Gabungkan seluruh Nota yang sudah terkirim/dikonfirmasi dan belum tertagih (monthly_invoice_id IS NULL)
     * untuk 1 RS pada periode YYYY-MM menjadi 1 MonthlyInvoice — menjamin 0 miss & 0 duplikasi.
     */
    public function generateForCustomerPeriod(int $customerId, string $billingPeriod, User $actor, ?string $notes = null): ?MonthlyInvoice
    {
        return DB::transaction(function () use ($customerId, $billingPeriod, $actor, $notes): ?MonthlyInvoice {
            $customer = Customer::query()->findOrFail($customerId);
            $start = Carbon::createFromFormat('Y-m', $billingPeriod)->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $billingPeriod)->endOfMonth()->toDateString();

            $eligibleOrders = SupplyOrder::query()
                ->where('customer_id', $customer->id)
                ->whereNull('monthly_invoice_id')
                ->where('status', 'delivered')
                ->whereDate('delivery_date', '>=', $start)
                ->whereDate('delivery_date', '<=', $end)
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($eligibleOrders->isEmpty()) {
                return null;
            }

            $total = 0.0;
            foreach ($eligibleOrders as $order) {
                if (empty($order->nota_number)) {
                    $order->update(['nota_number' => SupplyOrder::generateNotaNumber()]);
                }
                $total += (float) $order->total_sell_amount;
            }

            $issueDate = now()->toDateString();
            $termDays = max(1, (int) ($customer->payment_term_days ?? 30));

            $invoice = MonthlyInvoice::create([
                'invoice_number' => MonthlyInvoice::generateInvoiceNumber($billingPeriod),
                'customer_id' => $customer->id,
                'billing_period' => $billingPeriod,
                'issue_date' => $issueDate,
                'due_date' => now()->addDays($termDays)->toDateString(),
                'status' => 'issued',
                'total_amount' => round($total, 2),
                'nota_count' => $eligibleOrders->count(),
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            SupplyOrder::query()
                ->whereIn('id', $eligibleOrders->pluck('id')->all())
                ->update(['monthly_invoice_id' => $invoice->id]);

            return $invoice->load(['customer', 'supplyOrders.items']);
        });
    }
}
