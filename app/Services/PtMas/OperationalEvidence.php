<?php

namespace App\Services\PtMas;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationalEvidence
{
    public static function save(?UploadedFile $file, string $type, int $id): void
    {
        if (! $file) {
            return;
        }
        $path = $file->store("evidence/$type", 'local');
        if (! $path) {
            throw ValidationException::withMessages(['evidence' => 'Bukti gagal diarsipkan. Coba lagi.']);
        }
        try {
            DB::table('operational_evidence')->insert(['kind' => $type, 'record_id' => $id, 'path' => $path, 'created_at' => now()]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function download(int $id): StreamedResponse
    {
        $path = DB::table('operational_evidence')->where('id', $id)->value('path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, basename($path), ['X-Content-Type-Options' => 'nosniff']);
    }
}
