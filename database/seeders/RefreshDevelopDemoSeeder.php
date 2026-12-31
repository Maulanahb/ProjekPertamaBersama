<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use App\Notifications\WorkflowHandoffNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RefreshDevelopDemoSeeder extends Seeder
{
    private const TABLES = [
        'order_intakes', 'supply_orders', 'supply_order_items', 'order_revisions', 'delivery_corrections',
        'monthly_invoices', 'receipt_allocations', 'material_receipts', 'material_receipt_details',
        'purchase_orders', 'purchase_order_details', 'ingredient_stock_transactions', 'operational_evidence',
        'daily_operational_snapshots', 'operational_expenses', 'notifications', 'monthly_targets',
        'ingredient_price_logs', 'market_price_notes', 'price_periods',
    ];

    public function run(): void
    {
        if (! app()->environment('testing') && ! (app()->environment('staging')
            && getenv('PTMAS_REFRESH_DEVELOP_DEMO') === 'develop'
            && DB::getDriverName() === 'pgsql'
            && preg_match('/(^|[_-])(dev|develop|staging)([_-]|$)/i', DB::getDatabaseName()))) {
            throw new RuntimeException('Penggantian data demo hanya untuk deploy develop di staging atau pengujian.');
        }

        DB::transaction(function (): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE '.implode(', ', self::TABLES).' IN SHARE ROW EXCLUSIVE MODE');
            }

            $this->backup();
            $this->clearPracticeTransactions();
            $this->fillMissingPricePeriods();
            $this->call(PtMasDemoSupplementSeeder::class);
            $this->fillMissingPricePeriods();
        });
    }

    private function backup(): void
    {
        $disk = Storage::disk('local');
        $directory = 'demo-backups/'.Str::uuid();
        foreach (self::TABLES as $table) {
            $path = "{$directory}/{$table}.json.gz";
            $data = gzencode(DB::table($table)->get()->toJson(JSON_THROW_ON_ERROR));
            if ($data === false || ! $disk->put($path, $data, 'private') || $disk->get($path) !== $data) {
                throw new RuntimeException("Cadangan {$table} gagal diverifikasi. Penggantian dibatalkan.");
            }
        }
        $this->command?->info("Cadangan transaksi terverifikasi di disk privat: {$directory}");
    }

    private function clearPracticeTransactions(): void
    {
        $intakes = DB::table('order_intakes')
            ->whereIn('source_type', ['excel', 'csv'])
            ->orWhere('parser_engine', 'like', '%spreadsheet%')
            ->orWhereRaw("LOWER(original_filename) LIKE '%.xls%' OR LOWER(original_filename) LIKE '%.csv'")
            ->orWhereRaw("LOWER(file_path) LIKE '%.xls%' OR LOWER(file_path) LIKE '%.csv'")
            ->orWhereIn('mime_type', ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv'])
            ->lockForUpdate()->pluck('id');

        /** Pertahankan seluruh nota satu PO dan satu invoice, termasuk tagihan campuran. */
        $invoices = collect();
        do {
            $before = $intakes->count() + $invoices->count();
            $orders = DB::table('supply_orders')
                ->whereIn('source_type', ['excel', 'csv'])
                ->orWhereIn('intake_id', $intakes)
                ->orWhereIn('id', DB::table('order_intakes')->select('supply_order_id')->whereNotNull('supply_order_id')->whereIn('id', $intakes))
                ->orWhereIn('monthly_invoice_id', $invoices)
                ->lockForUpdate()->get(['id', 'intake_id', 'monthly_invoice_id']);
            $intakes = $intakes
                ->merge($orders->pluck('intake_id')->filter())
                ->merge(DB::table('order_intakes')->whereIn('supply_order_id', $orders->pluck('id'))->pluck('id'))
                ->unique();
            $invoices = $orders->pluck('monthly_invoice_id')->filter()->unique();
        } while ($before !== $intakes->count() + $invoices->count());

        $orderIds = $orders->pluck('id');
        $receipts = DB::table('receipt_allocations as a')
            ->join('supply_order_items as i', 'i.id', '=', 'a.supply_order_item_id')
            ->join('material_receipt_details as d', 'd.id', '=', 'a.material_receipt_detail_id')
            ->whereIn('i.supply_order_id', $orderIds)->pluck('d.material_receipt_id')->unique();

        DB::table('operational_evidence')->where('kind', 'revision')->whereIn('record_id',
            DB::table('order_revisions')->select('id')->whereNotIn('supply_order_id', $orderIds))->delete();
        DB::table('operational_evidence')->where('kind', 'receipt')->whereNotIn('record_id', $receipts)->delete();
        DB::table('ingredient_stock_transactions')->whereRaw('LOWER(reference_type) IN (?, ?)', ['supply_order', 'supply_order_waste'])
            ->whereNotIn('reference_id', $orderIds)->delete();
        DB::table('ingredient_stock_transactions')->whereRaw('LOWER(reference_type) IN (?, ?)', ['material_receipt', 'materialreceipt'])
            ->whereNotIn('reference_id', $receipts)->delete();
        $obsoleteNotifications = DB::table('notifications')->where('type', WorkflowHandoffNotification::class)
            ->get(['id', 'data'])->reject(fn (object $notification): bool => $orderIds->contains(
                json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR)['supply_order_id'] ?? null
            ))->pluck('id');
        DB::table('notifications')->whereIn('id', $obsoleteNotifications)->delete();

        DB::table('receipt_allocations')->whereIn('supply_order_item_id',
            DB::table('supply_order_items')->select('id')->whereNotIn('supply_order_id', $orderIds))->delete();
        foreach (['order_revisions', 'delivery_corrections', 'supply_order_items'] as $table) {
            DB::table($table)->whereNotIn('supply_order_id', $orderIds)->delete();
        }
        DB::table('supply_orders')->whereNotIn('id', $orderIds)->delete();
        DB::table('order_intakes')->whereNotIn('id', $intakes)->delete();
        DB::table('monthly_invoices')->whereNotIn('id', $invoices)->delete();
        DB::table('material_receipt_details')->whereNotIn('material_receipt_id', $receipts)->delete();
        DB::table('material_receipts')->whereNotIn('id', $receipts)->delete();
        DB::table('purchase_orders')->whereNotIn('id', DB::table('material_receipts')->select('purchase_order_id')->whereNotNull('purchase_order_id'))->delete();
        DB::table('daily_operational_snapshots')->delete();
        DB::table('operational_expenses')->delete();
        DB::table('market_price_notes')->orderByDesc('id')->pluck('id')->each(
            fn (int $id): int => DB::table('market_price_notes')->where('id', $id)->delete()
        );
    }

    /** Salin periode terbit terdekat hanya untuk bulan yang benar-benar kosong, termasuk tanpa draf. */
    private function fillMissingPricePeriods(): void
    {
        $owner = User::where('role', 'super_admin')->where('status', 'aktif')->firstOrFail();
        $current = today()->toImmutable()->startOfMonth();
        $customers = Customer::where('is_active', true)->pluck('id')->prepend(null);
        foreach ($customers as $customerId) {
            $scope = $customerId === null
                ? DB::table('price_periods')->whereNull('customer_id')
                : DB::table('price_periods')->where('customer_id', $customerId);
            foreach ([$current->subMonth(), $current] as $start) {
                $end = $start->endOfMonth()->toDateString();
                if ((clone $scope)->where('starts_on', '<=', $end)->where('ends_on', '>=', $start->toDateString())->exists()) {
                    continue;
                }

                $published = (clone $scope)->whereNotNull('published_at');
                $source = (clone $published)->where('ends_on', '<', $start->toDateString())->latest('ends_on')->first()
                    ?? $published->oldest('starts_on')->first();
                if (! $source) {
                    continue;
                }

                DB::table('price_periods')->insert([
                    'customer_id' => $customerId, 'starts_on' => $start->toDateString(), 'ends_on' => $end,
                    'prices' => $source->prices, 'published_at' => $start, 'created_by' => $owner->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
