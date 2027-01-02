<?php

namespace App\Console\Commands;

use App\Services\PtMas\DailySnapshotService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CaptureDailySnapshotCommand extends Command
{
    protected $signature = 'ptmas:capture-daily-snapshot {date? : Tanggal snapshot YYYY-MM-DD (default hari ini)} {--days=1 : Jumlah hari mundur untuk backfill}';

    protected $description = 'Simpan rekap tutup buku harian (omzet, HPP, laba, biaya lain, stok akhir) ke tabel daily_operational_snapshots';

    public function handle(DailySnapshotService $service): int
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $rawDate = $this->argument('date');
        $endDate = is_string($rawDate) && trim($rawDate) !== ''
            ? Carbon::parse($rawDate, $tz)->startOfDay()
            : Carbon::now($tz)->startOfDay();

        $days = max(1, min(365, (int) $this->option('days')));

        for ($i = $days - 1; $i >= 0; $i--) {
            $target = $endDate->copy()->subDays($i);
            $snap = $service->captureForDate($target);
            $this->info(sprintf(
                '[%s] Snapshot tersimpan: %d PO, %d nota, Omzet Rp%s, Estimasi Bersih Rp%s',
                $snap->snapshot_date->toDateString(),
                $snap->po_incoming_count,
                $snap->nota_final_count,
                number_format((float) $snap->revenue_amount, 0, ',', '.'),
                number_format((float) $snap->estimated_net_profit, 0, ',', '.'),
            ));
        }

        return self::SUCCESS;
    }
}
