<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\ExportDataJob;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    }

    public function test_guest_cannot_access_export(): void
    {
        $response = $this->get(route('export.data', ['module' => 'customers', 'format' => 'excel']));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_export_customers_to_excel_csv(): void
    {
        Customer::factory()->create(['name' => 'RSUD Kanjuruhan']);

        $response = $this->actingAs($this->admin)->get(route('export.data', ['module' => 'customers', 'format' => 'excel']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('data-rumah-sakit-', (string) $response->headers->get('content-disposition'));
    }

    public function test_authenticated_user_can_stream_csv_using_lazy_by_id(): void
    {
        Customer::factory()->create(['name' => 'RS Panti Nirmala']);

        $response = $this->actingAs($this->admin)->get(route('export.data', ['module' => 'customers', 'format' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('data-rumah-sakit-', (string) $response->headers->get('content-disposition'));
    }

    public function test_authenticated_user_can_download_pdf_and_view_printable_mode(): void
    {
        Ingredient::factory()->create(['name' => 'Bawang Merah Brebes']);

        $response = $this->actingAs($this->admin)->get(route('export.data', ['module' => 'ingredients', 'format' => 'pdf']));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $response->headers->get('content-type')));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        $printResponse = $this->actingAs($this->admin)->get(route('export.data', ['module' => 'ingredients', 'format' => 'pdf', 'mode' => 'print']));
        $printResponse->assertOk();
        $printResponse->assertViewIs('exports.print');
        $printResponse->assertSee('Laporan Rekapitulasi Katalog &amp; Stok Bahan Baku', false);
        $printResponse->assertSee('Bawang Merah Brebes');
    }

    public function test_user_can_dispatch_export_to_background_queue_worker(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)->get(route('export.data', ['module' => 'customers', 'format' => 'queue']));

        $response->assertRedirect();
        Queue::assertPushed(ExportDataJob::class, function ($job) {
            return $job->module === 'customers' && $job->format === 'csv';
        });
    }

    public function test_export_data_job_executes_and_writes_file_to_storage(): void
    {
        Storage::fake('local');
        Customer::factory()->create(['name' => 'Rumah Sakit Bunda']);

        $job = new ExportDataJob('customers', 'csv', $this->admin->id);
        $job->handle(app(ExportService::class));

        $files = Storage::disk('local')->allFiles('exports');
        $this->assertNotEmpty($files);
        $content = Storage::disk('local')->get($files[0]);
        $this->assertStringContainsString('Rumah Sakit Bunda', $content);
    }

    public function test_deleted_catering_export_modules_return_404(): void
    {
        $this->actingAs($this->admin)->get(route('export.data', ['module' => 'products', 'format' => 'excel']))->assertNotFound();
        $this->actingAs($this->admin)->get(route('export.data', ['module' => 'catering-orders', 'format' => 'excel']))->assertNotFound();
    }

    public function test_benchmark_memory_command_runs_successfully(): void
    {
        $this->artisan('benchmark:memory')
            ->assertSuccessful();
    }

    public function test_master_data_pdf_export_supports_dual_signature_mode(): void
    {
        $modules = ['ingredients', 'customers', 'suppliers'];

        foreach ($modules as $module) {
            $response = $this->actingAs($this->admin)->get(route('export.data', ['module' => $module, 'format' => 'pdf', 'mode' => 'print']));
            $response->assertOk()
                ->assertSee('Mode Cetak Fleksibel')
                ->assertSee('directSignatureCanvas')
                ->assertSee('Ttd Otomatis')
                ->assertSee('Cetak Dokumen / Simpan PDF');
        }
    }

    public function test_export_data_job_timeout_is_strictly_less_than_database_queue_retry_after(): void
    {
        $job = new ExportDataJob('ingredients', 'csv');
        $retryAfter = (int) config('queue.connections.database.retry_after', 90);

        $this->assertLessThan($retryAfter, $job->timeout);
        $this->assertSame(60, $job->timeout);
    }
}
