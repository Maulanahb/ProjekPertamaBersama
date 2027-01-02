<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OwnerSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View as BladeView;
use Tests\TestCase;

class DocumentWebSignaturePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_must_opt_in_before_final_documents_use_a_signature_and_can_revoke_it(): void
    {
        Storage::fake('local');
        $this->withoutVite();
        [$owner, $order, $invoice] = $this->documents();
        $this->actingAs($owner);
        $service = app(OwnerSignatureService::class);
        $this->assertNull($service->resolveDataUri());
        $this->assertDocumentSignatures($order, $invoice, null);

        $signature = $this->signature();
        $this->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $signature])
            ->assertOk()->assertJsonPath('ok', true);
        Storage::disk('local')->assertExists('signatures/owner-signature.png');
        $storedUri = $service->resolveDataUri();
        $this->assertNotNull($storedUri);
        $this->assertStringStartsWith('data:image/png;base64,', $storedUri);
        $this->assertDocumentSignatures($order, $invoice, $storedUri);

        $this->deleteJson(route('admin.owner-signature.destroy'))->assertOk()->assertJsonPath('ok', true);
        Storage::disk('local')->assertMissing(OwnerSignatureService::STORAGE_PATH);
        $this->assertNull($service->resolveDataUri());
        $this->assertDocumentSignatures($order, $invoice, null);
    }

    public function test_signature_mutations_and_preset_reject_guests_non_owners_and_invalid_or_truncated_png_data(): void
    {
        Storage::fake('local');
        $store = route('admin.owner-signature.store');
        $destroy = route('admin.owner-signature.destroy');
        $preset = route('admin.owner-signature.preset');
        $this->assertFileDoesNotExist(public_path('images/ttd-pak-iwan.png'));
        $this->postJson($store)->assertUnauthorized();
        $this->deleteJson($destroy)->assertUnauthorized();
        $this->get($preset)->assertRedirect(route('login'));

        $owner = $this->owner();
        $this->actingAs($owner);
        $presetResponse = $this->get($preset)->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $cacheControl = strtolower((string) $presetResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $rawPresetBytes = (string) file_get_contents(app(OwnerSignatureService::class)->presetPath());
        $truncatedPng = 'data:image/png;base64,'.base64_encode(substr($rawPresetBytes, 0, 33));
        foreach (['', 'data:image/jpeg;base64,abcd', 'data:image/png;base64,!!!', 'data:image/png;base64,abcd', $truncatedPng] as $invalid) {
            $this->postJson($store, ['signature_data_url' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors('signature_data_url');
        }
        Storage::disk('local')->assertMissing(OwnerSignatureService::STORAGE_PATH);

        Storage::disk('local')->put(OwnerSignatureService::STORAGE_PATH, 'corrupt');
        $this->assertNull(app(OwnerSignatureService::class)->resolveDataUri());
        $signature = $this->signature();
        app(OwnerSignatureService::class)->saveFromDataUrl($signature);
        $savedUri = app(OwnerSignatureService::class)->resolveDataUri();
        $users = [
            User::factory()->gudang()->create(),
            User::factory()->customer(Customer::factory()->create()->id)->create(),
            User::factory()->admin()->create(),
        ];
        foreach ($users as $user) {
            $this->actingAs($user)->get($preset)->assertForbidden();
            $this->actingAs($user)->postJson($store)->assertForbidden();
            $this->actingAs($user)->deleteJson($destroy)->assertForbidden();
        }
        $this->assertSame($savedUri, app(OwnerSignatureService::class)->resolveDataUri());
    }

    public function test_drafts_and_warehouse_documents_never_receive_the_saved_signature(): void
    {
        Storage::fake('local');
        $this->withoutVite();
        [$owner, $order, $invoice] = $this->documents();
        app(OwnerSignatureService::class)->saveFromDataUrl($this->signature());
        $this->actingAs(User::factory()->gudang()->create());
        $this->assertUnsignedNota($order)->assertSee('SURAT JALAN')->assertDontSee('Harga Kontrak')
            ->assertDontSee('42.500')->assertDontSee('425.000')->assertDontSee('34.000')
            ->assertDontSee('signatureCanvas')->assertDontSee('Ttd Iwan');
        $this->get(route('monthly-invoices.print', $invoice))->assertForbidden();

        $order->update(['status' => 'confirmed', 'delivered_at' => null, 'monthly_invoice_id' => null]);
        $invoice->update(['status' => 'draft']);
        $this->actingAs($owner);
        $this->assertUnsignedNota($order)->assertSee('DRAF');
        $this->assertPdfSignature(route('monthly-invoices.pdf', $invoice), 'pdf.ptmas-invoice', null);
        $this->get(route('monthly-invoices.print', $invoice))->assertOk()->assertSee('DRAF')
            ->assertViewHas('ownerSignatureDataUri', null)->assertDontSee('Simpan Permanen')->assertDontSee('signatureCanvas');

        $this->actingAs(User::factory()->customer($order->customer_id)->create());
        $this->get(route('monthly-invoices.print', $invoice))->assertForbidden();
        $this->get(route('supply-orders.nota-print', $order))->assertForbidden();
        $this->assertPdfSignature(route('supply-orders.draft-nota-pdf', $order), 'pdf.ptmas-nota', null);
    }

    public function test_web_print_is_scoped_to_the_customer_and_hides_internal_data_and_permanent_controls(): void
    {
        Storage::fake('local');
        $this->withoutVite();
        [, $order, $invoice] = $this->documents();
        $signature = $this->signature();
        app(OwnerSignatureService::class)->saveFromDataUrl($signature);
        $savedUri = app(OwnerSignatureService::class)->resolveDataUri();
        $urls = [route('supply-orders.nota-print', $order), route('monthly-invoices.print', $invoice)];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->customer($order->customer_id)->create());
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertSee('signatureCanvas')->assertSee('425.000')
                ->assertViewHas('ownerSignatureDataUri', $savedUri)->assertDontSee('Ttd Otomatis')
                ->assertDontSee('Ttd Iwan')->assertDontSee('Tanda Tangani (Iwan)')
                ->assertDontSee('Simpan Permanen')->assertDontSee('Hapus TTD Permanen')
                ->assertDontSee('CATATAN INTERNAL')->assertDontSee('CATATAN BARIS INTERNAL')
                ->assertDontSee('CATATAN RAHASIA')->assertDontSee('34.000');
        }
        $this->get(route('portal.orders.show', $order))
            ->assertOk()
            ->assertDontSee('CATATAN INTERNAL')
            ->assertDontSee('CATATAN BARIS INTERNAL');
    }

    public function test_price_list_uses_the_official_letterhead(): void
    {
        $this->view('pdf.price-period', [
            'customer' => null,
            'period' => (object) ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
            'prices' => [],
        ])->assertSee('PT. Manggala Areta Solusindo')
            ->assertSee('Ruko Griya Maharaja AR5')->assertSee('+62 81 25 25 5334')
            ->assertSee('DAFTAR HARGA KONTRAK')->assertSee('kop-logo');
    }

    private function assertUnsignedNota(SupplyOrder $order): TestResponse
    {
        $this->assertPdfSignature(route('supply-orders.nota-pdf', $order), 'pdf.ptmas-nota', null);

        return $this->get(route('supply-orders.nota-print', $order))->assertOk()
            ->assertViewHas('ownerSignatureDataUri', null)->assertDontSee('Simpan Permanen')->assertDontSee('Ttd Otomatis');
    }

    private function assertDocumentSignatures(SupplyOrder $order, MonthlyInvoice $invoice, ?string $signature): void
    {
        $this->assertPdfSignature(route('supply-orders.nota-pdf', $order), 'pdf.ptmas-nota', $signature);
        $this->assertPdfSignature(route('monthly-invoices.pdf', $invoice), 'pdf.ptmas-invoice', $signature);
        foreach ([route('supply-orders.nota-print', $order), route('monthly-invoices.print', $invoice)] as $url) {
            $this->get($url)->assertOk()->assertViewHas('ownerSignatureDataUri', $signature)
                ->assertSee('PT. Manggala Areta Solusindo')->assertSee('logo-ptmas-mark.png')
                ->assertSee('digitalSignatureApp')->assertSee('signatureCanvas')->assertSee('sessionStorage.setItem')
                ->assertSee('Ttd Otomatis')->assertSee('owner-signature\/preset', false)
                ->assertSee('Simpan Permanen (TTD Pemilik)')->assertSee('Hapus TTD Permanen')
                ->assertSee('Pemilik PT MAS Supply')->assertSee('( ............................................ )');
        }
    }

    private function assertPdfSignature(string $url, string $template, ?string $signature): void
    {
        $data = null;
        View::composer($template, static function (BladeView $view) use (&$data): void {
            $data = $view->getData();
        });
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertIsArray($data);
        $this->assertSame($signature, $data['ownerSignatureDataUri']);
        $html = view($template, $data)->render();
        $this->assertStringContainsString('PT. Manggala Areta Solusindo', $html);
        $this->assertStringContainsString('Ruko Griya Maharaja AR5', $html);
        $this->assertStringContainsString('+62 81 25 25 5334', $html);
        $this->assertStringContainsString('class="kop-logo"', $html);
        $this->assertStringContainsString('>Iwan<', $html);
        $this->assertStringContainsString('Pemilik PT MAS Supply', $html);
        $this->assertStringContainsString('( ............................................ )', $html);
        $this->assertSame($signature ? 1 : 0, substr_count($html, 'class="sign-img"'));
        if ($signature) {
            $this->assertSame(1, substr_count($html, $signature));
        }
    }

    private function owner(): User
    {
        return method_exists(User::class, 'isSuperAdmin')
            ? User::factory()->superAdmin()->create()
            : User::factory()->admin()->create();
    }

    private function signature(): string
    {
        return 'data:image/png;base64,'.base64_encode((string) file_get_contents(app(OwnerSignatureService::class)->presetPath()));
    }

    /** @return array{User, SupplyOrder, MonthlyInvoice} */
    private function documents(): array
    {
        $owner = $this->owner();
        $hospital = Customer::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'PO-011226-HPSN',
            'nota_number' => '011226-HPSN',
            'customer_id' => $hospital->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 08:30:00',
            'status' => 'delivered',
            'total_sell_amount' => 425000,
            'total_cost_amount' => 340000,
            'notes' => 'CATATAN INTERNAL PENGIRIMAN',
            'created_by' => $owner->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 42500,
            'subtotal_sell' => 425000,
            'unit_cost_snapshot' => 34000,
            'subtotal_cost' => 340000,
            'notes' => 'CATATAN BARIS INTERNAL',
        ]);

        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0099',
            'customer_id' => $hospital->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-28',
            'due_date' => '2027-01-27',
            'payment_term_days' => 30,
            'nota_count' => 1,
            'total_amount' => 425000,
            'adjustment_amount' => 0,
            'status' => 'issued',
            'notes' => 'CATATAN RAHASIA ADMIN INVOICE',
            'created_by' => $owner->id,
        ]);

        $order->update(['monthly_invoice_id' => $invoice->id]);

        return [$owner, $order, $invoice];
    }
}
