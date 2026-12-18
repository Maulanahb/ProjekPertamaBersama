<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;

class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    private const DIGITS = 6;

    /**
     * Hasilkan kunci rahasia Base32 acak yang aman secara kriptografis (160-bit / 32 karakter Base32).
     */
    public function generateSecret(int $length = 32): string
    {
        $alphabet = self::BASE32_ALPHABET;
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, 31)];
        }

        return $secret;
    }

    /**
     * Hitung kode TOTP 6 digit sesuai standar RFC 6238 (HMAC-SHA1, interval 30 detik).
     */
    public function getCode(string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $counter = (int) floor($timestamp / self::PERIOD);
        $binarySecret = $this->base32Decode($secret);

        // Pack 64-bit big-endian counter
        $binaryCounter = pack('N*', 0, $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $binarySecret, true);

        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $truncated % (10 ** self::DIGITS);

        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verifikasi kode TOTP 6 digit dengan toleransi pergeseran waktu ±$window langkah (±30 detik default).
     */
    public function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $normalized = preg_replace('/\s+/', '', trim($code)) ?? '';

        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        $timestamp ??= time();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = $this->getCode($secret, $timestamp + ($offset * self::PERIOD));

            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Buat URI otpauth:// standar untuk Google Authenticator, Microsoft Authenticator, atau Authy.
     */
    public function getProvisioningUri(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'PT MAS Supply');
        $label = rawurlencode($issuer.':'.$user->email);

        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ]);

        return "otpauth://totp/{$label}?{$query}";
    }

    /**
     * Format kunci rahasia dalam kelompok 4 karakter agar mudah diketik manual.
     */
    public function formatSecret(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    /**
     * Hasilkan daftar kode pemulihan sekali pakai.
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;

        for ($i = 0; $i < $count; $i++) {
            $part1 = '';
            $part2 = '';
            for ($j = 0; $j < 5; $j++) {
                $part1 .= $alphabet[random_int(0, $max)];
                $part2 .= $alphabet[random_int(0, $max)];
            }
            $codes[] = "{$part1}-{$part2}";
        }

        return $codes;
    }

    /**
     * Dekode string Base32 (RFC 4648) ke byte mentah.
     */
    private function base32Decode(string $secret): string
    {
        $cleaned = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');

        if ($cleaned === '') {
            throw new RuntimeException('Kunci rahasia TOTP tidak valid.');
        }

        $lookup = array_flip(str_split(self::BASE32_ALPHABET));
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $length = strlen($cleaned);
        for ($i = 0; $i < $length; $i++) {
            $char = $cleaned[$i];
            if (! isset($lookup[$char])) {
                continue;
            }

            $buffer = ($buffer << 5) | $lookup[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
