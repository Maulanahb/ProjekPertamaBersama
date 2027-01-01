<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PtMas\OwnerSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OwnerSignatureController extends Controller
{
    public function preset(Request $request, OwnerSignatureService $signatureService): BinaryFileResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $path = $signatureService->presetPath();
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request, OwnerSignatureService $signatureService): JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'signature_data_url' => ['required', 'string', 'max:750000'],
        ], [
            'signature_data_url.required' => 'Data tanda tangan pemilik wajib dikirim.',
            'signature_data_url.max' => 'Ukuran data tanda tangan terlalu besar.',
        ]);

        $signatureService->saveFromDataUrl($validated['signature_data_url']);

        return response()->json([
            'ok' => true,
            'message' => 'Tanda tangan pemilik berhasil disimpan permanen.',
        ]);
    }

    public function destroy(Request $request, OwnerSignatureService $signatureService): JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $signatureService->resetToDefault();

        return response()->json([
            'ok' => true,
            'message' => 'Tanda tangan pemilik permanen dihapus. Kolom tanda tangan kembali kosong untuk tinta basah.',
        ]);
    }
}
