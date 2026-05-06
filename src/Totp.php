<?php
/**
 * src/Totp.php — Implémentation TOTP (RFC 6238) sans dépendance externe
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 16): string
    {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }
        return $secret;
    }

    public static function getCode(string $secret, ?int $timeSlot = null): string
    {
        $timeSlot ??= (int)floor(time() / 30);
        $key     = self::base32Decode($secret);
        $counter = pack('N*', 0) . pack('N*', $timeSlot);
        $hmac    = hash_hmac('sha1', $counter, $key, true);
        $offset  = ord($hmac[19]) & 0x0F;
        $code    = (
            ((ord($hmac[$offset])     & 0x7F) << 24) |
            ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
            ((ord($hmac[$offset + 2]) & 0xFF) <<  8) |
             (ord($hmac[$offset + 3]) & 0xFF)
        ) % 1_000_000;
        return str_pad((string)$code, 6, '0', STR_PAD_LEFT);
    }

    /** Accepte ±window créneaux de 30 s pour tolérer le décalage d'horloge */
    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) return false;
        $slot = (int)floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::getCode($secret, $slot + $i), $code)) return true;
        }
        return false;
    }

    /** URL otpauth:// pour QR code (généré côté client) */
    public static function getOtpAuthUrl(string $secret, string $username, string $issuer = 'BigDataTycoon'): string
    {
        return 'otpauth://totp/'
            . rawurlencode($issuer . ':' . $username)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=6&period=30';
    }

    private static function base32Decode(string $input): string
    {
        $map  = array_flip(str_split(self::ALPHABET));
        $bits = '';
        foreach (str_split(strtoupper(str_replace('=', '', $input))) as $char) {
            if (!isset($map[$char])) continue;
            $bits .= str_pad(decbin($map[$char]), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8) break;
            $bytes .= chr(bindec($byte));
        }
        return $bytes;
    }
}
