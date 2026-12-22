<?php

namespace Database\Seeders;

use App\Http\Controllers\SupplyOrderController;
use App\Models\Customer;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class HerminaPilotSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Data latihan hanya untuk SQLite lokal.');
        }

        DB::transaction(function (): void {
            $admin = User::where('role', 'admin')->where('status', 'aktif')->firstOrFail();
            $day = today()->toDateString();
            $samples = [
                'HTKP' => ['Pasien', 'ayam dada/paha', 1, 0.5],
                'HKPN' => ['Karyawan', 'Wortel', 2, 2],
                'HPSN' => ['Dokter', 'tomat', 1, 1.25],
                'HBBD' => null,
            ];
            foreach ($samples as $code => $sample) {
                $customer = Customer::where('nota_code', $code)->where('is_active', true)->lockForUpdate()->sole();
                $account = User::where('customer_id', $customer->id)->where('role', 'customer')->where('status', 'aktif')->first();
                if (! $account) {
                    $password = getenv('PTMAS_DEMO_'.$code.'_PASSWORD');
                    if (! $password || strlen($password) < 16) {
                        throw new RuntimeException("Isi PTMAS_DEMO_{$code}_PASSWORD untuk akun latihan baru.");
                    }
                    $account = User::create([
                        'name' => $customer->name, 'role' => 'customer', 'customer_id' => $customer->id,
                        'status' => 'aktif', 'email' => 'customer@'.strtolower($code).'.test',
                        'password' => Hash::make($password),
                    ]);
                }
                $ref = 'DEMO-HERMINA-'.$code;
                if (! $sample || SupplyOrder::withTrashed()->where('external_po_number', $ref)->exists()) {
                    continue;
                }

                [$purpose, $name, $quantity, $weight] = $sample;
                $pricing = PricePeriodService::quote($day, $customer->id);
                $sku = collect($pricing->prices)->filter(fn (array $row): bool => strcasecmp($row['name'], $name) === 0 && strtolower($row['unit']) === 'kg')->keys()->first();
                if (! $sku) {
                    throw new RuntimeException("Kontrak {$code} belum memuat {$name} kg.");
                }
                $items = [['raw_name' => $name, 'ingredient_id' => $sku, 'unit' => 'kg', 'quantity' => $quantity]];
                $payload = ['order_date' => $day, 'delivery_date' => $day, 'items' => $items, 'nota_category' => $purpose,
                    'po_number' => OrderIntake::poNumber($customer, true), 'confirmed_price_source' => $pricing->fallback];
                $draft = OrderIntake::create([
                    'customer_id' => $customer->id, 'uploaded_by' => $account->id, 'external_po_number' => $ref,
                    'source_type' => 'text', 'parser_engine' => 'local_text_parser', 'status' => 'needs_review',
                    'raw_text' => "{$name} {$quantity} kg", 'file_hash' => hash('sha256', $ref),
                    'parsed_payload' => $payload, 'delivery_date' => $day,
                ]);
                $order = app(OrderIntakeApprovalService::class)->approve($draft, $payload, $admin);
                $request = Request::create('/', 'POST', [
                    'status' => 'delivered', 'realization_date' => $day,
                    'items' => [['id' => $order->items->sole()->id, 'delivered_quantity' => $weight]],
                ]);
                $request->setUserResolver(fn (): User => $admin);
                app(SupplyOrderController::class)->fulfill($request, $order);
                if ($order->refresh()->status !== 'delivered') {
                    throw new RuntimeException("Gagal menyelesaikan {$ref}. Periksa stok.");
                }
            }
        });
    }
}
