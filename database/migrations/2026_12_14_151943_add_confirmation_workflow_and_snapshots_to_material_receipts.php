<?php

use App\Enums\MaterialReceiptStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan alur konfirmasi Gudang & snapshot historis pada penerimaan bahan.
     * Aman untuk PostgreSQL/Supabase maupun SQLite; data lama berstatus Completed/confirmed
     * dipertahankan status & stoknya sambil melengkapi metadata audit dan snapshot yang kosong.
     */
    public function up(): void
    {
        if (Schema::hasTable('material_receipts')) {
            // 1. Izinkan received_by nullable agar draft dari Admin tidak langsung dianggap diterima Gudang
            if (Schema::hasColumn('material_receipts', 'received_by')) {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE material_receipts ALTER COLUMN received_by DROP NOT NULL');
                } else {
                    Schema::table('material_receipts', function (Blueprint $table): void {
                        $table->unsignedBigInteger('received_by')->nullable()->change();
                    });
                }
            }

            // 2. Tambahkan kolom alur status, audit konfirmasi/tolak/batal, dan snapshot supplier/PO
            Schema::table('material_receipts', function (Blueprint $table): void {
                if (! Schema::hasColumn('material_receipts', 'supplier_id')) {
                    $table->foreignId('supplier_id')
                        ->nullable()
                        ->constrained('vendors')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_receipts', 'supplier_name_snapshot')) {
                    $table->string('supplier_name_snapshot', 255)->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'po_number_snapshot')) {
                    $table->string('po_number_snapshot', 100)->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'created_by')) {
                    $table->foreignId('created_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_receipts', 'status')) {
                    $table->string('status', 50)->default(MaterialReceiptStatus::PendingConfirmation->value);
                }

                if (! Schema::hasColumn('material_receipts', 'confirmed_by')) {
                    $table->foreignId('confirmed_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_receipts', 'confirmed_at')) {
                    $table->timestamp('confirmed_at')->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'confirmation_notes')) {
                    $table->text('confirmation_notes')->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'rejected_by')) {
                    $table->foreignId('rejected_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_receipts', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'cancelled_by')) {
                    $table->foreignId('cancelled_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_receipts', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable();
                }

                if (! Schema::hasColumn('material_receipts', 'cancellation_reason')) {
                    $table->text('cancellation_reason')->nullable();
                }
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX IF NOT EXISTS idx_material_receipts_status ON material_receipts (status)');
                DB::statement("ALTER TABLE material_receipts ALTER COLUMN status SET DEFAULT 'pending_confirmation'");
            } else {
                try {
                    Schema::table('material_receipts', function (Blueprint $table): void {
                        $table->index('status', 'idx_material_receipts_status');
                    });
                } catch (Throwable) {
                    // Index sudah ada
                }
            }
        }

        if (Schema::hasTable('material_receipt_details')) {
            Schema::table('material_receipt_details', function (Blueprint $table): void {
                if (! Schema::hasColumn('material_receipt_details', 'ingredient_name_snapshot')) {
                    $table->string('ingredient_name_snapshot', 255)->nullable();
                }

                if (! Schema::hasColumn('material_receipt_details', 'unit_price')) {
                    $table->decimal('unit_price', 14, 2)->nullable();
                }
            });
        }

        // 3. Backfill idempoten untuk data lama tanpa mengubah status 'Completed' maupun saldo stok
        if (Schema::hasTable('material_receipts')) {
            $confirmedRawStatuses = MaterialReceiptStatus::confirmedValues();

            $legacyReceipts = DB::table('material_receipts')->orderBy('id')->get();
            foreach ($legacyReceipts as $rc) {
                $updates = [];
                $statusStr = (string) ($rc->status ?? '');

                if ($rc->created_by === null && $rc->received_by !== null) {
                    $updates['created_by'] = $rc->received_by;
                }

                if (in_array($statusStr, $confirmedRawStatuses, true)) {
                    if ($rc->confirmed_by === null && $rc->received_by !== null) {
                        $updates['confirmed_by'] = $rc->received_by;
                    }
                    if ($rc->confirmed_at === null) {
                        $updates['confirmed_at'] = $rc->created_at ?? ($rc->receipt_date ? $rc->receipt_date.' 00:00:00' : now());
                    }
                }

                if ($rc->purchase_order_id !== null && Schema::hasTable('purchase_orders')) {
                    $po = DB::table('purchase_orders')->where('id', $rc->purchase_order_id)->first();
                    if ($po) {
                        if ($rc->po_number_snapshot === null) {
                            $updates['po_number_snapshot'] = $po->order_number;
                        }
                        if ($rc->supplier_id === null && $po->vendor_id !== null) {
                            $updates['supplier_id'] = $po->vendor_id;
                        }
                        if ($rc->supplier_name_snapshot === null && $po->vendor_id !== null && Schema::hasTable('vendors')) {
                            $vendorName = DB::table('vendors')->where('id', $po->vendor_id)->value('name');
                            if ($vendorName !== null) {
                                $updates['supplier_name_snapshot'] = $vendorName;
                            }
                        }
                    }
                } elseif ($rc->supplier_id !== null && $rc->supplier_name_snapshot === null && Schema::hasTable('vendors')) {
                    $vendorName = DB::table('vendors')->where('id', $rc->supplier_id)->value('name');
                    if ($vendorName !== null) {
                        $updates['supplier_name_snapshot'] = $vendorName;
                    }
                }

                if ($updates !== []) {
                    DB::table('material_receipts')->where('id', $rc->id)->update($updates);
                }
            }
        }

        if (Schema::hasTable('material_receipt_details') && Schema::hasTable('ingredients')) {
            $details = DB::table('material_receipt_details')
                ->whereNull('ingredient_name_snapshot')
                ->get(['id', 'material_receipt_id', 'ingredient_id', 'unit_price']);

            $ingredientNames = DB::table('ingredients')->pluck('name', 'id');

            foreach ($details as $det) {
                $detUpdates = [];
                if (isset($ingredientNames[$det->ingredient_id])) {
                    $detUpdates['ingredient_name_snapshot'] = $ingredientNames[$det->ingredient_id];
                }
                if ($det->unit_price === null && Schema::hasTable('material_receipts') && Schema::hasTable('purchase_order_details')) {
                    $poId = DB::table('material_receipts')->where('id', $det->material_receipt_id)->value('purchase_order_id');
                    if ($poId !== null) {
                        $poPrice = DB::table('purchase_order_details')
                            ->where('purchase_order_id', $poId)
                            ->where('ingredient_id', $det->ingredient_id)
                            ->whereNull('deleted_at')
                            ->value('price');
                        if ($poPrice !== null) {
                            $detUpdates['unit_price'] = $poPrice;
                        }
                    }
                }
                if ($detUpdates !== []) {
                    DB::table('material_receipt_details')->where('id', $det->id)->update($detUpdates);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('material_receipt_details')) {
            Schema::table('material_receipt_details', function (Blueprint $table): void {
                foreach (['ingredient_name_snapshot', 'unit_price'] as $col) {
                    if (Schema::hasColumn('material_receipt_details', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('material_receipts')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('DROP INDEX IF EXISTS idx_material_receipts_status');
            }

            Schema::table('material_receipts', function (Blueprint $table): void {
                foreach (['supplier_id', 'confirmed_by', 'rejected_by', 'cancelled_by'] as $fkCol) {
                    if (Schema::hasColumn('material_receipts', $fkCol)) {
                        $table->dropConstrainedForeignId($fkCol);
                    }
                }

                foreach ([
                    'supplier_name_snapshot',
                    'po_number_snapshot',
                    'confirmed_at',
                    'confirmation_notes',
                    'rejected_at',
                    'rejection_reason',
                    'cancelled_at',
                    'cancellation_reason',
                ] as $col) {
                    if (Schema::hasColumn('material_receipts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
