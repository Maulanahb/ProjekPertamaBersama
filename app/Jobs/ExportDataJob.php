<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\File;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExportDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public int $timeout = 60;

    public function __construct(
        public string $module,
        public string $format,
        public ?int $userId = null,
        public ?string $search = null,
        public bool $includeBuyPrice = false,
        public bool $includeStock = true,
        public ?bool $includeSellPrice = null,
    ) {}

    public function handle(ExportService $exportService): void
    {
        if ($this->userId === null) {
            Log::warning("ExportDataJob dibatalkan: userId tidak tersedia untuk modul {$this->module}.");

            return;
        }

        $actor = User::query()->find($this->userId);
        if (! $actor || ! $actor->isActive() || ! ($actor->isAdmin() || $actor->isGudang())) {
            Log::warning("ExportDataJob dibatalkan: aktor #{$this->userId} tidak aktif atau tidak berwenang mengekspor {$this->module}.");

            return;
        }

        if ($this->module === 'customers' && ! $actor->isAdmin()) {
            Log::warning("ExportDataJob dibatalkan: aktor #{$this->userId} bukan Admin untuk modul customers.");

            return;
        }

        if ($this->module === 'suppliers' && ! $actor->canAccessWarehouse()) {
            Log::warning("ExportDataJob dibatalkan: aktor #{$this->userId} tidak berwenang mengekspor modul suppliers.");

            return;
        }

        $effectiveIncludeStock = $this->includeStock && $actor->canAccessWarehouse();
        $effectiveIncludeSellPrice = ($this->includeSellPrice ?? $this->includeBuyPrice) && $actor->isAdmin();
        $effectiveIncludeBuyPrice = $this->includeBuyPrice && $actor->isSuperAdmin();

        Log::info("Worker memulai proses latar belakang ekspor {$this->module} ({$this->format}) untuk user ID {$this->userId}");

        $config = match ($this->module) {
            'customers' => [
                'query' => $exportService->customerQuery($this->search),
                'headers' => $exportService->customerHeaders(),
                'mapper' => fn ($c) => $exportService->mapCustomer($c),
            ],
            'ingredients' => [
                'query' => $exportService->ingredientQuery($this->search),
                'headers' => $exportService->ingredientHeaders($effectiveIncludeBuyPrice, $effectiveIncludeStock, $effectiveIncludeSellPrice),
                'mapper' => fn ($i) => $exportService->mapIngredient($i, $effectiveIncludeBuyPrice, $effectiveIncludeStock, $effectiveIncludeSellPrice),
            ],
            'suppliers' => [
                'query' => $exportService->supplierQuery($this->search),
                'headers' => $exportService->supplierHeaders(),
                'mapper' => fn ($s) => $exportService->mapSupplier($s),
            ],
            default => null,
        };

        if (! $config) {
            Log::warning("Modul ekspor {$this->module} tidak ditemukan oleh worker.");

            return;
        }

        $filename = "exports/{$this->module}-".now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.csv';

        $tempPath = tempnam(sys_get_temp_dir(), 'ptmas_export_');
        if (! $tempPath) {
            Log::error("Gagal membuat temporary file untuk ekspor {$this->module}");

            return;
        }

        $handle = null;

        try {
            $handle = fopen($tempPath, 'w');
            if ($handle === false) {
                Log::error("Gagal membuka temporary file untuk ekspor {$this->module}");

                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ExportService::sanitizeCsvRow($config['headers']), ',', '"', '');

            /** @var Builder $query */
            $query = $config['query'];
            $mapper = $config['mapper'];

            foreach ($query->lazyById(100) as $record) {
                fputcsv($handle, ExportService::sanitizeCsvRow($mapper($record)), ',', '"', '');
            }

            fclose($handle);
            $handle = null;

            Storage::disk('local')->putFileAs('exports', new File($tempPath), basename($filename));

            Log::info("Worker berhasil menyelesaikan ekspor berkas: {$filename}");
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            @unlink($tempPath);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("ExportDataJob gagal untuk modul {$this->module}: ".$exception->getMessage());
    }
}
