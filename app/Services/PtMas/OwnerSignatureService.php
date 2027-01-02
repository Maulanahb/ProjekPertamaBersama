<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OwnerSignatureService
{
    public const STORAGE_PATH = 'signatures/owner-signature.png';

    public const PRESET_RELATIVE_PATH = 'resources/assets/signatures/ttd-pak-iwan.png';

    private const DATA_URL_PREFIX = 'data:image/png;base64,';

    private const MAX_BYTES = 524288;

    private const MIN_DIMENSION = 20;

    private const MAX_DIMENSION = 2000;

    public function presetPath(): string
    {
        return base_path(self::PRESET_RELATIVE_PATH);
    }

    public function hasCustomSignature(): bool
    {
        return Storage::disk('local')->exists(self::STORAGE_PATH);
    }

    public function resolveDataUri(): ?string
    {
        if (! $this->hasCustomSignature()) {
            return null;
        }

        $customBytes = Storage::disk('local')->get(self::STORAGE_PATH);
        if (is_string($customBytes) && $this->isValidPngBytes($customBytes)) {
            return self::DATA_URL_PREFIX.base64_encode($customBytes);
        }

        return null;
    }

    public function saveFromDataUrl(string $dataUrl): void
    {
        $trimmed = trim($dataUrl);
        if (! str_starts_with($trimmed, self::DATA_URL_PREFIX)) {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Format tanda tangan harus berupa data URL PNG (data:image/png;base64,...).',
            ]);
        }

        $encoded = substr($trimmed, strlen(self::DATA_URL_PREFIX));
        $bytes = base64_decode($encoded, true);

        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Data gambar tanda tangan tidak dapat didekode.',
            ]);
        }

        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Ukuran tanda tangan maksimal 512 KB.',
            ]);
        }

        $normalizedBytes = $this->normalizePngBytes($bytes);
        if ($normalizedBytes === null) {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Berkas tanda tangan harus berupa gambar PNG valid berukuran 20x20 hingga 2000x2000 piksel.',
            ]);
        }

        $stored = Storage::disk('local')->put(self::STORAGE_PATH, $normalizedBytes);
        if (! $stored) {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Gagal menyimpan tanda tangan pemilik. Silakan coba lagi.',
            ]);
        }
    }

    public function resetToDefault(): void
    {
        if ($this->hasCustomSignature() && ! Storage::disk('local')->delete(self::STORAGE_PATH)) {
            throw ValidationException::withMessages([
                'signature_data_url' => 'Gagal menghapus tanda tangan pemilik. Silakan coba lagi.',
            ]);
        }
    }

    private function isValidPngBytes(string $bytes): bool
    {
        return $this->normalizePngBytes($bytes) !== null;
    }

    private function normalizePngBytes(string $bytes): ?string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (! is_array($info)) {
            return null;
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $mime = (string) ($info['mime'] ?? '');

        if ($mime !== 'image/png'
            || $width < self::MIN_DIMENSION
            || $width > self::MAX_DIMENSION
            || $height < self::MIN_DIMENSION
            || $height > self::MAX_DIMENSION) {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return $bytes;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $encoded = imagepng($image, null, 6);
        $reencoded = ob_get_clean();
        imagedestroy($image);

        if (! $encoded || ! is_string($reencoded) || $reencoded === '' || strlen($reencoded) > self::MAX_BYTES) {
            return null;
        }

        return $reencoded;
    }
}
