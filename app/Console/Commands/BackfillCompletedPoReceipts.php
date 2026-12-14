<?php

namespace App\Console\Commands;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BackfillCompletedPoReceipts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase-orders:backfill-receipts';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Melengkapi catatan Penerimaan Bahan (MaterialReceipt) untuk PO historis berstatus selesai/diterima tanpa menggandakan stok';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $orders = PurchaseOrder::query()
            ->with('details')
            ->whereIn('status', [PurchaseOrderStatus::Received->value, 'completed'])
            ->whereDoesntHave('materialReceipts')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            $this->info('Seluruh PO berstatus diterima/selesai sudah memiliki catatan Penerimaan Bahan.');

            return self::SUCCESS;
        }

        $fallbackUserId = User::query()->orderBy('id')->value('id');
        if (! $fallbackUserId) {
            $this->warn('Tidak ada pengguna di database untuk mencatat penerima historis.');

            return self::FAILURE;
        }

        $createdCount = 0;

        DB::transaction(function () use ($orders, $fallbackUserId, &$createdCount): void {
            foreach ($orders as $po) {
                $receiptDate = Carbon::parse($po->expected_date ?? $po->order_date ?? now());

                $receipt = MaterialReceipt::create([
                    'purchase_order_id' => $po->id,
                    'supplier_id' => $po->vendor_id,
                    'po_number_snapshot' => $po->order_number,
                    'created_by' => $po->created_by ?? $fallbackUserId,
                    'received_by' => $po->created_by ?? $fallbackUserId,
                    'confirmed_by' => $po->created_by ?? $fallbackUserId,
                    'confirmed_at' => $receiptDate->copy()->startOfDay(),
                    'status' => MaterialReceiptStatus::Confirmed->value,
                    'receipt_number' => MaterialReceipt::generateReceiptNumber($receiptDate),
                    'receipt_date' => $receiptDate->format('Y-m-d'),
                    'notes' => "Penyelarasan riwayat penerimaan historis untuk PO {$po->order_number}.",
                ]);

                foreach ($po->details as $detail) {
                    MaterialReceiptDetail::create([
                        'material_receipt_id' => $receipt->id,
                        'ingredient_id' => $detail->ingredient_id,
                        'quantity' => $detail->quantity,
                        'unit' => $detail->unit,
                        'unit_price' => $detail->price,
                        'condition' => MaterialCondition::Baik,
                        'notes' => "Data historis dari {$po->order_number} (tanpa perubahan ulang saldo stok).",
                    ]);
                }

                if ($po->getRawOriginal('status') === 'completed') {
                    DB::table('purchase_orders')
                        ->where('id', $po->id)
                        ->update(['status' => PurchaseOrderStatus::Received->value]);
                }

                $createdCount++;
            }
        });

        $this->info("Berhasil melengkapi {$createdCount} catatan Penerimaan Bahan untuk PO historis.");

        return self::SUCCESS;
    }
}
