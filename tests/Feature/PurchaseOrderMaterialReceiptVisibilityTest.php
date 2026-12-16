<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseOrderMaterialReceiptVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_ordered_and_partially_received_pos_appear_in_material_receipts_page_for_gudang_and_admin(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $supplier = Supplier::factory()->create(['name' => 'CV Sumber Bahan', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create(['name' => 'Ayam Kampung', 'unit' => 'kg', 'is_active' => true]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-VIS-0001',
            'vendor_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::PartiallyReceived,
            'created_by' => $gudang->id,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 35000,
            'subtotal' => 700000,
        ]);

        // Gudang melihat PO Diterima Sebagian di halaman Penerimaan Bahan beserta tombol Buat PO
        $this->actingAs($gudang)
            ->get(route('material-receipts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Index')
                ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['purchase-orders.manage'] ?? false) === true)
                ->where('pendingPurchaseOrders', fn ($pos): bool => collect($pos)->contains(
                    fn ($item): bool => ($item['order_number'] ?? null) === 'PO-VIS-0001'
                        && ($item['vendor_name'] ?? null) === 'CV Sumber Bahan'
                ))
            );

        // Admin melihat PO tersebut sekaligus izin tombol langsung Catat Penerimaan
        $this->actingAs($admin)
            ->get(route('material-receipts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Index')
                ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['material-receipts.create'] ?? false) === true)
                ->where('pendingPurchaseOrders', fn ($pos): bool => collect($pos)->contains('order_number', 'PO-VIS-0001'))
            );

        $indexSource = (string) file_get_contents(resource_path('js/Pages/MaterialReceipts/Index.tsx'));
        $this->assertStringContainsString('Purchase Order Menunggu Penerimaan', $indexSource);
        $this->assertStringContainsString('Buat PO Bahan Baku', $indexSource);
        $this->assertStringContainsString('Catat Penerimaan', $indexSource);
    }

    public function test_po_status_cannot_be_manually_changed_to_partially_received_without_confirmed_receipt(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $supplier = Supplier::factory()->create(['is_active' => true]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-LOCK-0001',
            'vendor_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $gudang->id,
        ]);

        $this->actingAs($gudang)
            ->patch(route('purchase-orders.update-status', $po), [
                'status' => PurchaseOrderStatus::PartiallyReceived->value,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertEquals(PurchaseOrderStatus::Ordered, $po->fresh()->status);
    }
}
