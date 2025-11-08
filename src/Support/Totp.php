<?php

namespace App\Support;

class Totp
{
    private const SECRET_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const TIME_STEP = 30;

    public static function generateSecret(int $length = 32): string
    {
        $alphabet = self::SECRET_ALPHABET;
        $secret = '';
        $alphabetLength = strlen($alphabet);

        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, $alphabetLength - 1)];
        }

        return $secret;
    }

    public static function getProvisioningUri(string $secret, string $email, string $issuer): string
    {
        $label = rawurlencode($issuer . ':' . $email);
        $issuerEncoded = rawurlencode($issuer);

        return sprintf('otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=%d', $label, $secret, $issuerEncoded, self::TIME_STEP);
    }

    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        return self::verifyAtTime($secret, $code, time(), $window);
    }

    public static function verifyAtTime(string $secret, string $code, int $timestamp, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $time = $timestamp;
        for ($offset = -$window; $offset <= $window; $offset++) {
            $calculated = self::generateCode($secret, $time + ($offset * self::TIME_STEP));
            if (hash_equals($calculated, $code)) {
                return true;
            }
        }

        return false;
    }

    public static function generateCode(string $secret, ?int $timestamp = null): string
    {
        $timestamp = $timestamp ?? time();
        $counter = intdiv($timestamp, self::TIME_STEP);
        $binary = pack('NN', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);

        $hash = hash_hmac('sha1', $binary, self::base32Decode($secret), true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = unpack('N', substr($hash, $offset, 4))[1];
        $truncated &= 0x7FFFFFFF;
        $code = $truncated % 1000000;

        return str_pad((string) $code, 6, '0', STR_PAD_LEFT);
    }

    private static function base32Decode(string $secret): string
    {
    $secret = strtoupper(str_replace('=', '', $secret));
        $alphabet = self::SECRET_ALPHABET;
        $charMap = array_flip(str_split($alphabet));
        $buffer = 0;
        $bitsLeft = 0;
        $result = '';

        foreach (str_split($secret) as $char) {
            if (!isset($charMap[$char])) {
                continue;
            }
            $buffer = ($buffer << 5) | $charMap[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $result .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $result;
    }
}
