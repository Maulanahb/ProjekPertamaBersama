<?php

namespace App\Services\PtMas;

use App\Models\MaterialReceipt;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationalEvidence
{
    public static function save(?UploadedFile $file, string $type, int $id): ?string
    {
        if (! $file) {
            return null;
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

        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(static function () use ($path): void {
                Storage::disk('local')->delete($path);
            });
        }

        return $path;
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $record = DB::table('operational_evidence')->where('id', $id)->first();
        abort_unless($record && $record->path, 404);

        $user = $request->user();
        if (! $user?->isSuperAdmin()) {
            abort_unless($user?->isGudang() && $record->kind === 'receipt', 403);
            $receipt = MaterialReceipt::query()->find($record->record_id, ['id', 'purchase_order_id', 'created_by']);
            abort_unless(
                $receipt instanceof MaterialReceipt
                    && $receipt->purchase_order_id === null
                    && (int) $receipt->created_by === (int) $user->id,
                403,
            );
        }

        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->download($record->path, basename($record->path), ['X-Content-Type-Options' => 'nosniff']);
    }
}
