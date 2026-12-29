<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PtMasE2eSeeder extends Seeder
{
    public const R4_02_TOTAL = 51;

    public const R4_02_PREFIX = 'TEST-R4-02-PO-';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'PtMasE2eSeeder hanya boleh dijalankan pada environment local atau testing.'
            );
        }

        $admin = User::query()
            ->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value])
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN email = 'admin@ptmas.test' THEN 0 WHEN role = 'super_admin' THEN 1 ELSE 2 END")
            ->first();

        $customer = Customer::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN city = 'Malang' THEN 0 ELSE 1 END")
            ->first();

        $ingredient = Ingredient::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN LOWER(name) = 'ayam dada/paha' THEN 0 ELSE 1 END")
            ->first();

        if (! $admin instanceof User || ! $customer instanceof Customer || ! $ingredient instanceof Ingredient) {
            throw new \RuntimeException(
                'Prasyarat PtMasE2eSeeder belum lengkap. Jalankan PtMasDemoSeeder terlebih dahulu pada DB uji terisolasi.'
            );
        }

        $uploaderId = User::query()
            ->where('role', UserRole::Customer->value)
            ->where('customer_id', $customer->id)
            ->whereNull('deleted_at')
            ->value('id') ?? $admin->id;

        $deliveryDate = now()->addDay()->toDateString();

        DB::transaction(function () use ($customer, $uploaderId, $ingredient, $deliveryDate): void {
            for ($index = 1; $index <= self::R4_02_TOTAL; $index++) {
                $poNumber = sprintf('%s%03d', self::R4_02_PREFIX, $index);
                $rawText = sprintf("%s\n- %s 5 %s", $poNumber, $ingredient->name, $ingredient->unit);

                OrderIntake::query()->updateOrCreate(
                    ['external_po_number' => $poNumber],
                    [
                        'customer_id' => $customer->id,
                        'uploaded_by' => $uploaderId,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                        'approved_by' => null,
                        'approved_at' => null,
                        'source_type' => 'text',
                        'parser_engine' => 'local_text_parser',
                        'nota_category' => null,
                        'delivery_date' => $deliveryDate,
                        'original_filename' => null,
                        'mime_type' => null,
                        'file_path' => null,
                        'file_hash' => hash('sha256', $poNumber),
                        'is_duplicate' => false,
                        'raw_text' => $rawText,
                        'parsed_payload' => [
                            'external_po_number' => $poNumber,
                            'delivery_date' => $deliveryDate,
                            'items' => [[
                                'raw_name' => $ingredient->name,
                                'quantity' => 5.0,
                                'unit' => $ingredient->unit,
                                'po_unit_price' => null,
                                'notes' => null,
                            ]],
                        ],
                        'review_draft' => null,
                        'status' => 'needs_review',
                        'review_version' => 1,
                        'supply_order_id' => null,
                        'notes' => 'Fixture E2E otomatis R4-02.',
                    ],
                );
            }
        });
    }
}
