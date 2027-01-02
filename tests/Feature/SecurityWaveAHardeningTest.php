<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\ExportDataJob;
use App\Jobs\ProcessIngredientImport;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ExportService;
use App\Services\MaterialReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityWaveAHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_documentation_excludes_database_credentials_and_obsolete_hosts(): void
    {
        $paths = [base_path('README.md'), base_path('DESIGN.md')];
        foreach (File::allFiles(base_path('docs'), true) as $file) {
            if (strtolower($file->getExtension()) === 'md') {
                $paths[] = $file->getPathname();
            }
        }

        $patterns = [
            'Kata sandi basis data' => '/\bDB_PASSWORD\h*=\h*["\x27]?(?!YOUR_(?:SUPABASE|LOCAL_PG)_PASSWORD\b|<[^>]+>|\$\{\w+\})[^\s"\x27`]+/i',
            'Identitas proyek' => '/\b(?:postgres\.|SUPABASE_PROJECT_ID\h*=\h*["\x27]?)(?!YOUR_PROJECT_ID\b)[a-z0-9-]+\b/i',
            'Host basis data' => '/\b(?:[\w-]+\.pooler\.supabase\.com|[a-z0-9]{20}\.supabase\.(?:co|com))\b/i',
            'URL koneksi dengan kata sandi' => '/\bpostgres(?:ql)?:\/\/[^\/\s:]+:[^\s@]+@/i',
            'Domain lama' => '/\bduckdns\.org\b/i',
        ];

        foreach ($paths as $path) {
            $contents = File::get($path);
            foreach ($patterns as $label => $pattern) {
                $this->assertSame(0, preg_match($pattern, $contents), "{$label} terdeteksi di {$path}");
            }
        }
    }

    public function test_export_print_view_safely_escapes_user_name_in_alpine_x_data(): void
    {
        $admin = User::factory()->create([
            'name' => "O'Brien'); alert(1); //",
            'role' => UserRole::SuperAdmin,
            'status' => UserStatus::Aktif,
        ]);

        Ingredient::factory()->create(['name' => 'Gula Pasir']);

        $response = $this->actingAs($admin)
            ->get(route('export.data', ['module' => 'ingredients', 'format' => 'pdf', 'mode' => 'print']));

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringNotContainsString("directSignatureExportApp('O'Brien", $html);
        $this->assertStringContainsString('directSignatureExportApp(', $html);
    }

    public function test_csv_formula_injection_is_neutralized_in_service_and_http_exports(): void
    {
        $this->assertSame("'=SUM(A1:A2)", ExportService::neutralizeCsvCell('=SUM(A1:A2)'));
        $this->assertSame("'+1+1", ExportService::neutralizeCsvCell('+1+1'));
        $this->assertSame("'-cmd|' /C calc'!A0", ExportService::neutralizeCsvCell("-cmd|' /C calc'!A0"));
        $this->assertSame("'@SUM(1,1)", ExportService::neutralizeCsvCell('@SUM(1,1)'));
        $this->assertSame("'\t=1+1", ExportService::neutralizeCsvCell("\t=1+1"));
        $this->assertSame("' =1+1", ExportService::neutralizeCsvCell(' =1+1'));
        $this->assertSame('-', ExportService::neutralizeCsvCell('-'));
        $this->assertSame('RSUD Dr. Saiful Anwar', ExportService::neutralizeCsvCell('RSUD Dr. Saiful Anwar'));

        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'status' => UserStatus::Aktif,
        ]);

        Customer::factory()->create([
            'name' => '=HYPERLINK("https://evil.test","Klik")',
            'phone' => '+628123456789',
        ]);

        $excelResponse = $this->actingAs($admin)
            ->get(route('export.data', ['module' => 'customers', 'format' => 'excel']));
        $excelResponse->assertOk();
        $excelBody = $excelResponse->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $excelBody);
        $this->assertStringContainsString("'+628123456789", $excelBody);

        $csvResponse = $this->actingAs($admin)
            ->get(route('export.data', ['module' => 'customers', 'format' => 'csv']));
        $csvResponse->assertOk();
        $csvBody = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csvBody);
    }

    public function test_export_data_job_revalidates_actor_status_and_role_before_writing(): void
    {
        Storage::fake('local');

        Customer::factory()->create(['name' => '=2+2 RS Uji']);
        Ingredient::factory()->create([
            'name' => 'Ikan Dori',
            'selling_price' => 55000,
            'standard_price' => 42000,
        ]);

        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'status' => UserStatus::TidakAktif,
        ]);

        (new ExportDataJob('customers', 'csv', $inactiveAdmin->id))->handle(app(ExportService::class));
        $this->assertEmpty(Storage::disk('local')->allFiles('exports'));

        $gudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        // Gudang dilarang ekspor customers walau job sudah telanjur masuk antrean
        (new ExportDataJob('customers', 'csv', $gudang->id))->handle(app(ExportService::class));
        $this->assertEmpty(Storage::disk('local')->allFiles('exports'));

        // Gudang mengekspor ingredients dengan includeBuyPrice=true tetap harus dikupas harga beli & jualnya
        (new ExportDataJob('ingredients', 'csv', $gudang->id, null, true))->handle(app(ExportService::class));
        $files = Storage::disk('local')->allFiles('exports');
        $this->assertCount(1, $files);
        $content = (string) Storage::disk('local')->get($files[0]);
        $this->assertStringNotContainsString('Harga Beli Pasar', $content);
        $this->assertStringNotContainsString('Harga Jual Kontrak', $content);
        $this->assertStringContainsString('Stok Saat Ini', $content);
        $this->assertStringNotContainsString('42.000', $content);

        // Admin Operasional mengekspor ingredients tetap harus dikupas stok & harga belinya walau job membawa flag true
        $operationalAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);
        Storage::disk('local')->delete($files);
        (new ExportDataJob('ingredients', 'csv', $operationalAdmin->id, null, true, true, true))->handle(app(ExportService::class));
        $adminFiles = Storage::disk('local')->allFiles('exports');
        $this->assertCount(1, $adminFiles);
        $adminContent = (string) Storage::disk('local')->get($adminFiles[0]);
        $this->assertStringNotContainsString('Stok Saat Ini', $adminContent);
        $this->assertStringNotContainsString('Stok Minimum', $adminContent);
        $this->assertStringNotContainsString('Harga Beli Pasar', $adminContent);
        $this->assertStringContainsString('Harga Jual Kontrak', $adminContent);
        $this->assertStringNotContainsString('42.000', $adminContent);
    }

    public function test_process_ingredient_import_job_aborts_and_cleans_file_for_revoked_or_non_admin_user(): void
    {
        Storage::fake('local');

        $gudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'status' => UserStatus::TidakAktif,
        ]);

        $csv = "name,category,unit\nBawang Bombay,Sayuran,kg\n";

        Storage::put('imports/revoked.csv', $csv);
        (new ProcessIngredientImport('imports/revoked.csv', $inactiveAdmin->id))->handle();
        $this->assertDatabaseMissing('ingredients', ['name' => 'Bawang Bombay']);
        $this->assertFalse(Storage::exists('imports/revoked.csv'));

        Storage::put('imports/gudang.csv', $csv);
        (new ProcessIngredientImport('imports/gudang.csv', $gudang->id))->handle();
        $this->assertDatabaseMissing('ingredients', ['name' => 'Bawang Bombay']);
        $this->assertFalse(Storage::exists('imports/gudang.csv'));
    }

    public function test_ingredient_csv_import_rejects_files_over_1000_rows_via_streaming(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'status' => UserStatus::Aktif,
        ]);

        $lines = ['name,category,unit'];
        for ($i = 1; $i <= 1001; $i++) {
            $lines[] = "Bahan Streaming {$i},Sayuran,kg";
        }

        $file = UploadedFile::fake()->createWithContent('oversized.csv', implode("\n", $lines));

        $response = $this->actingAs($admin)
            ->post(route('ingredients.import'), ['csv' => $file]);

        $response->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('ingredients', 0);
    }

    public function test_confirm_receipt_rejects_cancelled_or_already_received_purchase_order_without_mutating_stock(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'status' => UserStatus::Aktif]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => UserStatus::Aktif]);
        $vendor = Supplier::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['current_stock' => 10, 'unit' => 'kg']);

        foreach ([PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Received] as $blockedStatus) {
            $po = PurchaseOrder::create([
                'vendor_id' => $vendor->id,
                'created_by' => $admin->id,
                'order_number' => 'PO-BLK-'.$blockedStatus->value,
                'order_date' => now()->toDateString(),
                'expected_date' => now()->addDay()->toDateString(),
                'status' => $blockedStatus,
                'total_amount' => 100000,
            ]);

            $receipt = MaterialReceipt::create([
                'receipt_number' => 'RC-BLK-'.$blockedStatus->value,
                'purchase_order_id' => $po->id,
                'supplier_id' => $vendor->id,
                'created_by' => $admin->id,
                'receipt_date' => now()->toDateString(),
                'status' => MaterialReceiptStatus::PendingConfirmation->value,
            ]);

            MaterialReceiptDetail::create([
                'material_receipt_id' => $receipt->id,
                'ingredient_id' => $ingredient->id,
                'quantity' => 5,
                'unit' => 'kg',
                'condition' => MaterialCondition::Baik->value,
            ]);

            try {
                app(MaterialReceiptService::class)->confirmReceipt($receipt, $gudang);
                $this->fail("Seharusnya menolak konfirmasi penerimaan untuk PO berstatus {$blockedStatus->value}.");
            } catch (ValidationException) {
                $this->assertSame(10.0, (float) $ingredient->fresh()->current_stock);
                $this->assertTrue($receipt->fresh()->isPendingConfirmation());
            }
        }
    }

    public function test_po_cannot_be_marked_received_prematurely_or_cancelled_after_confirmed_receipt(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'status' => UserStatus::Aktif]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => UserStatus::Aktif]);
        $vendor = Supplier::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['current_stock' => 0, 'unit' => 'kg']);

        $po = PurchaseOrder::create([
            'vendor_id' => $vendor->id,
            'created_by' => $admin->id,
            'order_number' => 'PO-PARTIAL-001',
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::Ordered,
            'total_amount' => 200000,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 10000,
            'subtotal' => 200000,
        ]);

        $partialReceipt = MaterialReceipt::create([
            'receipt_number' => 'RC-PARTIAL-001',
            'purchase_order_id' => $po->id,
            'supplier_id' => $vendor->id,
            'created_by' => $admin->id,
            'receipt_date' => now()->toDateString(),
            'status' => MaterialReceiptStatus::PendingConfirmation->value,
        ]);

        MaterialReceiptDetail::create([
            'material_receipt_id' => $partialReceipt->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 8,
            'unit' => 'kg',
            'condition' => MaterialCondition::Baik->value,
        ]);

        app(MaterialReceiptService::class)->confirmReceipt($partialReceipt, $gudang);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);

        // Tidak boleh lompat manual ke Received sebelum 20 kg terpenuhi
        $this->actingAs($admin)
            ->patch(route('purchase-orders.update-status', $po), [
                'status' => PurchaseOrderStatus::Received->value,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);

        // Tidak boleh dibatalkan setelah sudah ada penerimaan bahan terkonfirmasi
        $this->actingAs($admin)
            ->patch(route('purchase-orders.update-status', $po), [
                'status' => PurchaseOrderStatus::Cancelled->value,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);
    }

    public function test_security_headers_include_coop_corp_and_omit_deprecated_xss_protection(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeaderMissing('X-XSS-Protection');
    }

    public function test_signature_modal_uses_session_storage_and_has_no_emoji(): void
    {
        $blade = (string) file_get_contents(resource_path('views/components/report-signature-modal.blade.php'));

        $this->assertStringNotContainsString('localStorage.setItem', $blade);
        $this->assertStringContainsString('sessionStorage.setItem', $blade);
        $this->assertStringNotContainsString('⚡', $blade);
    }
}
