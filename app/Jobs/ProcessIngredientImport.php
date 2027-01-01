<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\IngredientImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessIngredientImport implements ShouldQueue
{
    use Queueable;

    private const MAX_ROWS = 1000;

    /**
     * Konfigurasi ketahanan antrean job.
     */
    public int $tries = 3;

    public array $backoff = [10, 60];

    public int $timeout = 60;

    public function __construct(
        public string $csvPath,
        public ?int $userId = null
    ) {}

    /**
     * Eksekusi import bahan baku di latar belakang secara idempotent dan per-chunk.
     * Memverifikasi ulang status aktif & role Admin sebelum memproses file yang antre.
     */
    public function handle(): void
    {
        if ($this->userId === null) {
            Log::warning('ProcessIngredientImport dibatalkan: userId tidak tersedia.');
            Storage::delete($this->csvPath);

            return;
        }

        $actor = User::query()->find($this->userId);
        if (! $actor || ! $actor->isActive() || ! $actor->isAdmin()) {
            Log::warning("ProcessIngredientImport dibatalkan: aktor #{$this->userId} tidak aktif atau bukan Admin.");
            Storage::delete($this->csvPath);

            return;
        }

        $fullPath = Storage::path($this->csvPath);

        if (! file_exists($fullPath)) {
            Log::warning("File CSV import tidak ditemukan: {$fullPath}");

            return;
        }

        $handle = null;

        try {
            $handle = fopen($fullPath, 'rb');
            if ($handle === false) {
                Log::warning("Gagal membuka berkas CSV import: {$fullPath}");

                return;
            }

            $header = null;
            $rows = [];

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $isEmptyRow = $row === [null]
                    || array_filter($row, static fn ($cell): bool => trim((string) $cell) !== '') === [];

                if ($isEmptyRow) {
                    continue;
                }

                if ($header === null) {
                    $header = array_map(
                        static fn ($h): string => trim(str_replace("\xEF\xBB\xBF", '', (string) $h)),
                        $row
                    );

                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    Log::warning('ProcessIngredientImport dibatalkan: berkas melebihi batas '.self::MAX_ROWS." baris (User ID: {$this->userId}).");

                    return;
                }

                $rows[] = $row;
            }

            if ($header === null || $rows === []) {
                return;
            }

            $result = app(IngredientImportService::class)->importRows(
                $rows,
                $header,
                $this->userId,
                allowStock: $actor->canAccessWarehouse(),
                allowBuyPrice: $actor->isSuperAdmin(),
            );

            Log::info("ProcessIngredientImport selesai: {$result['created']} baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati (User ID: {$this->userId})");
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            Storage::delete($this->csvPath);
        }
    }

    /**
     * Penanganan kegagalan job.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('ProcessIngredientImport gagal: '.$exception->getMessage());
        Storage::delete($this->csvPath);
    }
}
