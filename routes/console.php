<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::call(function (): void {
    if (Schema::hasTable('idempotency_keys')) {
        DB::table('idempotency_keys')
            ->where('created_at', '<', now()->subHours(24))
            ->delete();
    }

    $disk = Storage::disk('local');
    if ($disk->exists('exports')) {
        $cutoff = now()->subHours(24)->getTimestamp();
        foreach ($disk->files('exports') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }
})->name('ptmas:prune-transient-artifacts')->daily()->withoutOverlapping();
