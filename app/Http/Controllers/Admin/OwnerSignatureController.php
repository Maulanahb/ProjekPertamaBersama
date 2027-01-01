<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PtMas\OwnerSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerSignatureController extends Controller
{
    public function store(Request $request, OwnerSignatureService $signatureService): JsonResponse
    {
        $user = $request->user();
        abort_unless(method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : $user->isAdmin(), 403);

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
        $user = $request->user();
        abort_unless(method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : $user->isAdmin(), 403);

        $signatureService->resetToDefault();

        return response()->json([
            'ok' => true,
            'message' => 'Tanda tangan pemilik permanen dihapus. Kolom tanda tangan kembali kosong untuk tinta basah.',
        ]);
    }
}
