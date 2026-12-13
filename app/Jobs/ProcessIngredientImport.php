<?php

namespace App\Jobs;

use App\Services\IngredientImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessIngredientImport implements ShouldQueue
{
    use Queueable;

    /**
     * Konfigurasi ketahanan antrean job (Materi Pertemuan 9 - Langkah 8).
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
     * Menggunakan chunking batch transaksi (Materi Pertemuan 9 - Langkah 7 & 8).
     */
    public function handle(): void
    {
        $fullPath = Storage::path($this->csvPath);

        if (! file_exists($fullPath)) {
            Log::warning("File CSV import tidak ditemukan: {$fullPath}");

            return;
        }

        $lines = file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (empty($lines)) {
            Storage::delete($this->csvPath);

            return;
        }

        $rows = array_map('str_getcsv', $lines);
        $header = array_shift($rows);

        // Bersihkan header dari spasi & BOM
        $header = array_map(fn ($h) => trim(str_replace("\xEF\xBB\xBF", '', (string) $h)), $header);

        $result = app(IngredientImportService::class)->importRows($rows, $header, $this->userId);

        Storage::delete($this->csvPath);

        Log::info("ProcessIngredientImport selesai: {$result['created']} baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati (User ID: {$this->userId})");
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
