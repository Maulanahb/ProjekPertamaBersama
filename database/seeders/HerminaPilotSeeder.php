<?php

namespace Database\Seeders;

use App\Http\Controllers\SupplyOrderController;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class HerminaPilotSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            throw new RuntimeException('Data latihan hanya untuk lokal, pengujian atau staging.');
        }

        DB::transaction(function (): void {
            $admin = User::whereIn('role', ['super_admin', 'admin'])
                ->where('status', 'aktif')
                ->orderByRaw("CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END")
                ->firstOrFail();
            $today = today()->toImmutable();
            $day = $today->toDateString();
            $openingStock = 50;
            $samples = [
                'HTKP' => ['Tangkuban Perahu Malang', 'Malang', 'Pasien', 'ayam dada/paha', 42500, 34000, 1, 0.5],
                'HKPN' => ['Kepanjen Malang', 'Kepanjen', 'Karyawan', 'Wortel', 22000, 18000, 2, 2],
                'HPSN' => ['Pasuruan', 'Pasuruan', 'Dokter', 'tomat', 22000, 18500, 1, 1.25],
                'HBBD' => ['Badung Bali', 'Badung', 'Pasien', 'tomat', 26500, 18500, 1, 1.25],
            ];
            foreach ($samples as $code => [$hospital, $city, $purpose, $name, $price, $unitCost, $quantity, $weight]) {
                $ref = 'DEMO-HERMINA-'.$code;
                if (SupplyOrder::withTrashed()->where('external_po_number', $ref)->exists()) {
                    continue;
                }
                $customer = Customer::withTrashed()->firstOrCreate(['nota_code' => $code], [
                    'name' => 'RS Hermina '.$hospital, 'city' => $city, 'is_active' => true,
                ]);
                $customer = Customer::where('nota_code', $code)->where('is_active', true)->lockForUpdate()->sole();
                if ($customer->name !== 'RS Hermina '.$hospital) {
                    throw new RuntimeException("Kode {$code} sudah dipakai RS lain.");
                }
                $account = User::where('customer_id', $customer->id)->where('role', 'customer')->where('status', 'aktif')->first();
                if (! $account) {
                    $password = getenv('PTMAS_DEMO_'.$code.'_PASSWORD') ?: Str::random(40);
                    if (! $password || strlen($password) < 16) {
                        throw new RuntimeException("Isi PTMAS_DEMO_{$code}_PASSWORD untuk akun latihan baru.");
                    }
                    $account = User::create([
                        'name' => $customer->name, 'role' => 'customer', 'customer_id' => $customer->id,
                        'status' => 'aktif', 'email' => 'customer@'.strtolower($code).'.test',
                        'password' => Hash::make($password),
                    ]);
                }
                if (! DB::table('price_periods')->where('customer_id', $customer->id)->exists()) {
                    $ingredient = Ingredient::firstOrCreate(['name' => $name, 'unit' => 'kg'], [
                        'category' => $code === 'HTKP' ? 'Hewani & Frozen' : 'Sayur & Buah',
                        'minimum_stock' => 0, 'current_stock' => $openingStock, 'is_active' => true,
                        'standard_price' => $unitCost, 'average_unit_cost' => $unitCost,
                        'inventory_value' => $openingStock * $unitCost, 'cost_incomplete' => false,
                    ]);
                    DB::table('price_periods')->insert([
                        'customer_id' => $customer->id,
                        'starts_on' => $today->startOfMonth()->toDateString(),
                        'ends_on' => $today->endOfMonth()->toDateString(),
                        'prices' => json_encode([$ingredient->id => ['name' => $name, 'unit' => 'kg', 'price' => $price]], JSON_THROW_ON_ERROR),
                        'published_at' => now(), 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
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
                    'version' => app(OrderRevisionService::class)->version($order),
                    'status' => 'delivered', 'weight_confirmed' => true, 'realization_date' => $day,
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
